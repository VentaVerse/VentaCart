<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiSyncLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Settings > API, Log tab: every call made to the store's API while Log API
 * calls is on. The page itself is the `api` settings section, which lists
 * the calls through list().
 */
class ApiSyncLogController extends Controller
{
    /** The calls the Log tab shows, after its search and its method and status filters. */
    public static function list(Request $request): LengthAwarePaginator
    {
        $query = ApiSyncLog::query()->orderBy('created_at', 'desc')->orderBy('id', 'desc');

        if ($request->filled('method')) {
            $query->where('method', $request->input('method'));
        }

        if ($request->filled('status')) {
            $query->where('status_code', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('endpoint', 'like', '%' . $search . '%')
                  ->orWhere('sku', 'like', '%' . $search . '%');
            });
        }

        // The kit pager's rows choice; anything else reads as the default.
        $perPage = (int) $request->query('per', 50);
        if (! in_array($perPage, [20, 50, 100], true)) {
            $perPage = 50;
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function destroyAll(): RedirectResponse
    {
        $count = ApiSyncLog::count();
        ApiSyncLog::truncate();

        return redirect()->route('admin.settings.section', ['section' => 'api', 'tab' => 'log'])
            ->with('success', "{$count} log(s) deleted.");
    }
}
