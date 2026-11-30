<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The app's own parts for the admin UI kit's layout (<x-layouts::admin>):
 * the sidebar entries this user may open, the brand, the account links and
 * the theme defaults. The kit is shared and knows nothing about the store;
 * everything specific to it is decided here.
 */
class AdminShell
{
    /**
     * The menu's icon names, mapped onto the kit's icon set. A name with no
     * match draws the kit's blank gap, so a new menu icon never breaks the
     * page.
     */
    private const ICONS = [
        'dashboard' => 'dashboard',
        'fulfillment' => 'truck',
        'orders' => 'receipt',
        'products' => 'box',
        'customers' => 'users',
        'pages' => 'file',
        'layers' => 'layers',
        'coupons' => 'megaphone',
        'modules' => 'plug',
        'settings' => 'settings',
    ];

    /**
     * Shares the browser's theme choice with the rest of the admin, so a
     * merchant who picked dark keeps it moving between old and new pages.
     */
    private const THEME_KEY = 'vTheme';

    /**
     * @return array{nav: list<array<string, mixed>>, home: string, brand: string, user: ?User,
     *     accountUrl: ?string, passwordUrl: ?string, logoutUrl: ?string, theme: string,
     *     themeKey: string, styles: list<string>}
     */
    public static function props(?User $user): array
    {
        return [
            'nav' => $user === null ? [] : self::nav(AdminNav::groups($user)),
            'home' => Route::has('admin.dashboard') ? route('admin.dashboard') : url('/'),
            'brand' => 'VentaCart',
            'user' => $user,
            'accountUrl' => Route::has('admin.profile.edit') ? route('admin.profile.edit') : null,
            // The kit's change-password dialog reads its errors from the
            // default error bag; the password controller answers in its own
            // bag, so the dialog would close on a mistake without saying
            // why. Password changes stay on the profile page until the two
            // agree.
            'passwordUrl' => null,
            'logoutUrl' => Route::has('logout') ? route('logout') : null,
            'theme' => 'light',
            'themeKey' => self::THEME_KEY,
            'styles' => [],
        ];
    }

    /**
     * The kit's nav entries from the admin menu's groups (already filtered to
     * what this user may open). An unlabeled group's items stand on their
     * own at the top level; a labeled group becomes a parent that opens its
     * items.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private static function nav(array $groups): array
    {
        $out = [];

        foreach ($groups as $group) {
            $items = array_map(fn (array $item) => self::entry($item, 'nav.' . $item['key']), $group['items']);

            if (($group['label'] ?? null) === null) {
                array_push($out, ...$items);

                continue;
            }

            $groupKey = 'nav.' . ($group['segment'] ?? $group['label']);

            $out[] = [
                'key' => $groupKey,
                'label' => (string) $group['label'],
                'url' => null,
                'icon' => self::ICONS[$group['icon'] ?? ''] ?? null,
                'route' => null,
                'params' => [],
                'families' => [],
                'children' => array_map(fn (array $item) => self::entry($item, $groupKey . '.' . $item['key']), $group['items']),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private static function entry(array $item, string $key): array
    {
        return [
            'key' => $key,
            'label' => (string) $item['label'],
            'url' => route($item['route']),
            'icon' => self::ICONS[$item['icon'] ?? ''] ?? null,
            'route' => $item['route'],
            'params' => [],
            'families' => [],
            'children' => [],
        ];
    }
}
