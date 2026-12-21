<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiSyncLog;
use App\Models\WebhookDelivery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Settings > API, Log tab: every call made to the store's API while Log API
 * calls is on, and every webhook delivery, in one list newest first. The
 * page itself is the `api` settings section, which lists them through list().
 */
class ApiSyncLogController extends Controller
{
    /** The type filter's choices: both, API calls only, webhook deliveries only. */
    public const TYPES = ['' => 'API and webhooks', 'api' => 'API', 'webhooks' => 'Webhooks'];

    /**
     * The rows the Log tab shows, after its type filter, search and method
     * and status filters. One UNION of the two tables, so the pager counts
     * and orders them together. The method filter is the API's alone, so it
     * leaves webhook deliveries out; the status filter reads a delivery's
     * last response code.
     */
    public static function list(Request $request): LengthAwarePaginator
    {
        $type = (string) $request->query('type', '');
        $method = $request->filled('method') ? (string) $request->input('method') : null;
        $status = $request->filled('status') ? (int) $request->input('status') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;

        $parts = [];

        if ($type !== 'webhooks') {
            $api = DB::table('api_sync_logs')->selectRaw(
                "'api' as kind, id, created_at, method, endpoint, sku, status_code, response_time_ms, ip_address,"
                . ' NULL as event, NULL as order_id, NULL as url, NULL as delivery_status, NULL as attempt'
            );
            if ($method !== null) {
                $api->where('method', $method);
            }
            if ($status !== null) {
                $api->where('status_code', $status);
            }
            if ($search !== null) {
                $api->where(fn (Builder $q) => $q->where('endpoint', 'like', '%' . $search . '%')
                    ->orWhere('sku', 'like', '%' . $search . '%'));
            }
            $parts[] = $api;
        }

        if ($type !== 'api' && $method === null) {
            $hooks = DB::table('webhook_deliveries')->selectRaw(
                "'webhook' as kind, id, created_at, NULL as method, NULL as endpoint, NULL as sku,"
                . ' response_code as status_code, response_time_ms, NULL as ip_address,'
                . ' event, order_id, url, status as delivery_status, attempt'
            );
            if ($status !== null) {
                $hooks->where('response_code', $status);
            }
            if ($search !== null) {
                // An order number, typed with or without its #.
                $number = ltrim($search, '#');
                if (ctype_digit($number)) {
                    $hooks->where('order_id', (int) $number);
                } else {
                    $hooks->whereRaw('1 = 0');
                }
            }
            $parts[] = $hooks;
        }

        // The kit pager's rows choice; anything else reads as the default.
        $perPage = (int) $request->query('per', 50);
        if (! in_array($perPage, [20, 50, 100], true)) {
            $perPage = 50;
        }

        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return DB::query()->fromSub($union, 'entries')
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString()
            ->through(function (object $row) {
                $row->created_at = $row->created_at ? Carbon::parse($row->created_at) : null;

                return $row;
            });
    }

    /** Both lists go: the API calls and the webhook deliveries. */
    public function destroyAll(): RedirectResponse
    {
        $count = ApiSyncLog::count() + WebhookDelivery::count();
        ApiSyncLog::truncate();
        // Not truncated: a queued try still looks its delivery up, and finds
        // nothing to do once the row is gone.
        WebhookDelivery::query()->delete();

        return redirect()->route('admin.settings.section', ['section' => 'api', 'tab' => 'log'])
            ->with('success', "{$count} log(s) deleted.");
    }
}
