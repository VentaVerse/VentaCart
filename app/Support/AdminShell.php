<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;

/**
 * The app's own parts for the admin UI kit's layout (<x-layouts::admin>):
 * the sidebar entries this user may open, the brand, the account links and
 * the theme defaults. The kit is shared and knows nothing about the store;
 * everything specific to it is decided here. A view composer hands these to
 * the layout for every prop a page did not pass itself.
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
        'monitor' => 'monitor',
        'coupons' => 'megaphone',
        'modules' => 'plug',
        'settings' => 'settings',
    ];

    /**
     * What a nav count is a count of, read out after the number ("12 to
     * pack"), by the entry's route. An entry not listed reads "waiting".
     */
    private const BADGE_LABELS = [
        'admin.fulfillment.index' => 'to pack',
        'admin.reviews.index' => 'pending',
    ];

    /**
     * Shares the browser's theme choice with the rest of the admin, so a
     * merchant who picked dark keeps it moving between pages.
     */
    private const THEME_KEY = 'vTheme';

    /**
     * The app's own Vite entries every admin page loads after the kit's: the stylesheet for
     * the pieces the app adds to the kit's frame (the command palette, the stored-secret
     * control, x-cloak), the admin script that runs them, and Alpine.
     *
     * @return list<string>
     */
    public static function frameEntries(): array
    {
        return ['resources/css/pages/frame.css', 'resources/js/admin/admin.js', 'resources/js/app.js'];
    }

    /**
     * @return array{nav: list<array<string, mixed>>, home: string, brand: string, logo: ?string,
     *     user: ?Authenticatable, accountUrl: ?string, passwordUrl: ?string, logoutUrl: ?string,
     *     theme: string, themeKey: string, search: ?array{label: string, hint: string}, styles: list<string>}
     */
    public static function props(?Authenticatable $user): array
    {
        return [
            'nav' => $user instanceof User ? self::nav(AdminNav::groups($user), NavBadges::counts()) : [],
            'home' => Route::has('admin.dashboard') ? route('admin.dashboard') : url('/'),
            // The person signed in runs a store; the store's own name and
            // logo (the ones set under Branding) are what the admin wears,
            // with the application's logo until one is uploaded.
            'brand' => StoreIdentity::name(),
            'logo' => StoreIdentity::adminLogoUrl(),
            'user' => $user,
            'accountUrl' => Route::has('admin.profile.edit') ? route('admin.profile.edit') : null,
            // Change password shows unless the user's group sets Change own password to None.
            'passwordUrl' => Route::has('password.update') && (! $user instanceof User || $user->hasPermission('own-password.view'))
                ? route('password.update') : null,
            'logoutUrl' => Route::has('logout') ? route('logout') : null,
            'theme' => 'light',
            'themeKey' => self::THEME_KEY,
            // The header's search button opens the command palette (it
            // listens for ui:search), which also answers Ctrl or Cmd+K.
            'search' => $user instanceof User ? ['label' => 'Search products, orders, customers', 'hint' => 'Ctrl K'] : null,
            'styles' => [],
        ];
    }

    /**
     * The kit's nav entries from the admin menu's groups (already filtered to
     * what this user may open). An unlabeled group's items stand on their
     * own at the top level; a labeled group becomes a parent that opens its
     * items.
     *
     * The kit lights the entry whose route is the current one, so only the
     * current entry (see current()) carries a route.
     *
     * @param  list<array<string, mixed>>  $groups
     * @param  array<string, int>  $badges  counts by route name
     * @return list<array<string, mixed>>
     */
    private static function nav(array $groups, array $badges): array
    {
        $routeName = request()->route()?->getName();
        $current = self::current($groups, $routeName);
        $out = [];

        foreach ($groups as $group) {
            $label = $group['label'] ?? null;
            $inGroup = $current !== null && $current['group'] === $label;

            if ($label === null) {
                foreach ($group['items'] as $item) {
                    $out[] = self::entry($item, 'nav.' . $item['key'], $inGroup && $current['item'] === $item['key'], $routeName, $badges);
                }

                continue;
            }

            $groupKey = 'nav.' . ($group['segment'] ?? $label);
            $children = array_map(
                fn (array $item) => self::entry($item, $groupKey . '.' . $item['key'], $inGroup && $current['item'] === $item['key'], $routeName, $badges),
                $group['items'],
            );
            // A page in the group that is none of its entries still opens
            // the group, so the sidebar shows where the merchant is.
            $groupOnly = $inGroup && $current['item'] === null;

            $out[] = [
                'key' => $groupKey,
                'label' => (string) $label,
                'url' => null,
                'icon' => self::ICONS[$group['icon'] ?? ''] ?? null,
                'route' => $groupOnly ? $routeName : null,
                'params' => [],
                'families' => [],
                'active' => $groupOnly,
                'children' => $children,
            ];
        }

        return $out;
    }

    /**
     * The menu entry this page belongs to, as the group label and item key.
     *
     * First the admin menu's own answer for this address
     * (AdminNav::activeItemKey), the one the breadcrumbs use: an extension's
     * page lights the entry it put in a work group, and every settings page
     * lights Settings. An address that names no entry (a page an extension
     * serves under its own folder, such as Fulfillment) falls back to the
     * entry whose route is this page's, or whose route family it belongs to
     * ("admin.fulfillment.settings" is in the family of
     * "admin.fulfillment.index"), the longest family winning. Failing both,
     * the address's group alone, or nothing.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return array{group: ?string, item: ?string}|null
     */
    private static function current(array $groups, ?string $routeName): ?array
    {
        $byPath = AdminNav::activeItemKey(request()->path());

        if (($byPath['item'] ?? null) !== null || $routeName === null || $routeName === '') {
            return $byPath;
        }

        $best = null;
        $bestWeight = -1;

        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $route = (string) $item['route'];
                $family = (string) preg_replace('/\.index$/', '', $route);
                $weight = match (true) {
                    $route === $routeName => PHP_INT_MAX,
                    str_starts_with($routeName, $family . '.') => strlen($family),
                    default => -1,
                };

                if ($weight > $bestWeight) {
                    $best = ['group' => $group['label'] ?? null, 'item' => (string) $item['key']];
                    $bestWeight = $weight;
                }
            }
        }

        return $best ?? $byPath;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $badges
     * @return array<string, mixed>
     */
    private static function entry(array $item, string $key, bool $active, ?string $routeName, array $badges): array
    {
        $route = (string) $item['route'];
        $count = (int) ($badges[$route] ?? 0);

        if (isset($item['children'])) {
            return self::dropdown($item, $key, $active, $routeName, $badges);
        }

        return [
            'key' => $key,
            'label' => (string) $item['label'],
            'url' => $item['url'] ?? route($route, $item['params'] ?? []),
            'icon' => self::ICONS[$item['icon'] ?? ''] ?? null,
            'route' => $active ? $routeName : null,
            'params' => [],
            'families' => [],
            'active' => $active,
            'badge' => $count > 0 ? $count : null,
            'badgeLabel' => self::BADGE_LABELS[$route] ?? null,
            'children' => [],
        ];
    }

    /**
     * A top-level entry that opens its children (and a label inside it that
     * opens its own). It is not a link itself, so the list it opens holds its
     * children only. While its page is the current one, the child whose route
     * and parameters match the page lights (the one naming the most
     * parameters wins); with none, the dropdown itself opens.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $badges
     * @return array<string, mixed>
     */
    private static function dropdown(array $item, string $key, bool $active, ?string $routeName, array $badges): array
    {
        // With no matching child, the dropdown itself is the current entry.
        $lit = $active ? (self::matchingChild($item['children'], $key, $routeName) ?? $key) : null;

        $build = function (array $children, string $prefix) use (&$build, $lit, $routeName, $badges): array {
            $out = [];
            foreach ($children as $child) {
                $childKey = $prefix . '.' . $child['key'];
                $out[] = isset($child['children'])
                    ? [
                        'key' => $childKey, 'label' => (string) $child['label'], 'url' => null, 'icon' => null,
                        'route' => null, 'params' => [], 'families' => [], 'active' => false,
                        'children' => $build($child['children'], $childKey),
                    ]
                    : self::entry($child, $childKey, $lit === $childKey, $routeName, $badges);
            }

            return $out;
        };
        $children = $build($item['children'], $key);

        return [
            'key' => $key,
            'label' => (string) $item['label'],
            'url' => null,
            'icon' => self::ICONS[$item['icon'] ?? ''] ?? null,
            'route' => $lit === $key ? $routeName : null,
            'params' => [],
            'families' => [],
            'active' => $lit === $key,
            'children' => $children,
        ];
    }

    /**
     * The nav key of the child whose
     * route is the current one and whose declared parameters all equal the
     * page's own; the child naming the most parameters wins. Null when none.
     *
     * @param  list<array<string, mixed>>  $children
     */
    private static function matchingChild(array $children, string $key, ?string $routeName): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        try {
            $given = request()->route()?->originalParameters() ?? [];
        } catch (\LogicException) {
            $given = [];
        }

        $best = null;
        $bestScore = -1;
        $walk = function (array $nodes, string $prefix) use (&$walk, &$best, &$bestScore, $routeName, $given): void {
            foreach ($nodes as $node) {
                $path = $prefix . '.' . $node['key'];
                if (isset($node['children'])) {
                    $walk($node['children'], $path);

                    continue;
                }
                if (($node['route'] ?? null) !== $routeName) {
                    continue;
                }
                $params = $node['params'] ?? [];
                foreach ($params as $name => $value) {
                    $current = $given[$name] ?? null;
                    if (! is_scalar($current) || (string) $current !== (string) $value) {
                        continue 2;
                    }
                }
                if (count($params) > $bestScore) {
                    $best = $path;
                    $bestScore = count($params);
                }
            }
        };
        $walk($children, $key);

        return $best;
    }
}
