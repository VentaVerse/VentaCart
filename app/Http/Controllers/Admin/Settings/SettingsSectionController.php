<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Currency;
use App\Models\ScheduledTask;
use App\Models\Setting;
use App\Support\ApiAbility;
use App\Support\SettingsNav;
use Illuminate\Support\Facades\Crypt;

class SettingsSectionController extends Controller
{
    /** section key => settings groups to load */
    private const SECTION_GROUPS = [
        'general' => ['general', 'identity'],
        'branding' => ['identity'],
        'mail' => ['mail'],
        'catalog' => ['category_page', 'filters', 'badges'],
        'checkout' => ['checkout', 'stock'],
        'currencies' => [],
        'api' => ['api'],
        'security' => ['security'],
        'scheduled-tasks' => [],
        'logs' => [],
        'maintenance' => ['maintenance'],
    ];

    public function show(string $section)
    {
        return $this->page($section, false);
    }

    /**
     * A settings section's page. landing: the page is the settings list's
     * own address, which shows the list with this section beside it.
     */
    public function page(string $section, bool $landing)
    {
        $item = SettingsNav::find($section);
        abort_if($item === null || $item['section'] === null || ! isset(self::SECTION_GROUPS[$section]), 404);

        $settings = [];
        foreach (self::SECTION_GROUPS[$section] as $group) {
            $settings[$group] = Setting::where('group', $group)->pluck('value', 'key')->all();
        }

        $data = ['item' => $item, 'settings' => $settings, 'landing' => $landing];

        if ($section === 'currencies') {
            $data['currencies'] = Currency::orderBy('is_default', 'desc')->orderBy('code')->get();
        }
        if ($section === 'scheduled-tasks') {
            $data['scheduledTasks'] = ScheduledTask::orderBy('id')->get();
        }
        if ($section === 'logs') {
            $data['scheduledTasks'] = ScheduledTask::orderBy('name')->get();
        }
        if ($section === 'api') {
            $data['keys'] = ApiKey::orderBy('label')->get();
            $data['webhooks'] = \App\Models\Webhook::orderBy('id')->get();
            $data['areas'] = ApiAbility::AREAS;
            $data['modes'] = ApiAbility::MODES;
            $data['logs'] = ApiSyncLogController::list(request());
        }
        return view("admin.settings.sections.{$section}", $data);
    }

    private function mask(array $group, array $keys): array
    {
        $masked = [];
        foreach ($this->plain($group, $keys) as $key => $plain) {
            $masked[$key] = str_repeat('•', max(strlen($plain) - 4, 0)).substr($plain, -4);
        }

        return $masked;
    }

    private function plain(array $group, array $keys): array
    {
        $plain = [];
        foreach ($keys as $key) {
            if (! empty($group[$key])) {
                try {
                    $plain[$key] = Crypt::decryptString($group[$key]);
                } catch (\Throwable) {
                    // Fallback: value may not be encrypted yet (e.g. ERP token stored plaintext).
                    // Mirrors ErpApiAuth's own decrypt-failure fallback.
                    $plain[$key] = $group[$key];
                }
            }
        }

        return $plain;
    }
}
