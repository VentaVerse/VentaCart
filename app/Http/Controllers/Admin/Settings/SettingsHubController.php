<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * The settings list's own page. It shows the list with General beside it:
 * General's own page, drawn by the same controller from the same data, so
 * its form posts to General's save route as it does at settings/general. On
 * a phone the same page shows the list alone (the layout decides by width,
 * which the server cannot see).
 */
class SettingsHubController extends Controller
{
    /** ?tab= values from the earlier tabbed settings page, by section key. */
    private const TAB_MAP = [
        'general' => 'general',
        'currency' => 'currencies',
        'checkout' => 'checkout',
        'mail' => 'mail',
        'api' => 'api',
        'security' => 'security',
        'automations' => 'scheduled-tasks',
        'scheduled-tasks' => 'scheduled-tasks',
    ];

    public function index(Request $request, SettingsSectionController $sections)
    {
        $tab = $request->query('tab');
        if (is_string($tab) && isset(self::TAB_MAP[$tab])) {
            // A ?tab= link lands here after its own redirect. Reflash so the
            // success or error toast survives this extra hop to the section
            // page instead of being consumed here and never shown.
            $request->session()->reflash();

            return redirect()->route('admin.settings.section', self::TAB_MAP[$tab]);
        }

        return $sections->page('general', true);
    }
}
