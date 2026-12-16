<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MaintenanceRequest;
use App\Models\Setting;
use App\Services\ThemeService;
use App\Support\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Saves Settings > Maintenance. The page itself is drawn by the settings section controller. */
class MaintenanceController extends Controller
{
    public function update(MaintenanceRequest $request, ThemeService $theme): RedirectResponse
    {
        $values = $request->values();

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                Setting::updateOrCreate(['group' => Maintenance::GROUP, 'key' => $key], ['value' => $value]);
            }
        });

        $theme->clearCache();

        return redirect()
            ->route('admin.settings.section', 'maintenance')
            ->with('success', $values['enabled'] === '1' ? 'Maintenance is on. Shoppers now see the maintenance page.' : 'Maintenance is off. The store is open.');
    }
}
