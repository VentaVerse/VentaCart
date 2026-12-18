<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

class AdminNav
{
    /**
     * The one nav registry: config/admin-nav.php (core's own entries)
     * merged with the entries ENABLED extensions declare in their own
     * manifests (ExtensionManager::navContributions()). An extension
     * entry names its 'group' (an EXISTING group label; extensions never
     * create groups, the menu-discipline rule) and optionally 'after'
     * (the item key to sit behind). Core wins key collisions; entries
     * for unknown groups are dropped. Installed themes may declare entries
     * the same way (theme.json "admin_nav"). An entry marked 'optional' is
     * left out until the store owner switches it on (AdminMenuSwitch).
     * Deliberately NOT memoized: the
     * manager's own caches make this cheap, and a memo would go stale
     * across test cases and lifecycle flips.
     */
    public static function registry(): array
    {
        $registry = config('admin-nav');

        try {
            $contributions = app(\App\Services\ExtensionManager::class)->navContributions();
        } catch (\Throwable) {
            $contributions = [];
        }

        foreach ($contributions as $entry) {
            $groupLabel = $entry['group'] ?? null;
            $after = $entry['after'] ?? null;
            unset($entry['group'], $entry['after']);

            if (! isset($entry['key'], $entry['label'], $entry['route'])) {
                continue;
            }

            if (($entry['optional'] ?? false) === true && ! AdminMenuSwitch::shown((string) $entry['key'])) {
                continue;
            }

            $entry += ['icon' => 'modules', 'permission' => null, 'keywords' => []];

            // An ungrouped entry whose 'after' names a group (its segment)
            // stands on its own directly below that whole group.
            if ($groupLabel === null && $after !== null) {
                $segments = array_map(fn (array $group) => $group['segment'] ?? null, $registry);
                $gi = array_search($after, $segments, true);

                if ($gi !== false) {
                    array_splice($registry, $gi + 1, 0, [['label' => null, 'items' => [$entry]]]);

                    continue;
                }
            }

            foreach ($registry as $gi => $group) {
                if (($group['label'] ?? null) !== $groupLabel) {
                    continue;
                }

                $keys = array_column($group['items'], 'key');

                if (in_array($entry['key'], $keys, true)) {
                    continue 2; // core wins; no duplicate keys
                }

                $pos = $after !== null ? array_search($after, $keys, true) : false;
                $pos = $pos === false ? count($group['items']) : $pos + 1;
                array_splice($registry[$gi]['items'], $pos, 0, [$entry]);

                continue 2;
            }
        }

        return $registry;
    }

    /**
     * Groups with items the given user may see. Null user = no filtering.
     *
     * Also drops any item whose named route isn't currently registered.
     * Every core-controller route always exists, so this is a no-op for
     * them — it only matters for the handful of reserved slots (e.g.
     * Fulfillment) that point at an extension-provided route name: that
     * route only exists while the extension is installed AND enabled
     * (ExtensionManager/BootExtensions). Without this guard, disabling the
     * extension from the Modules page — or a fresh install that never
     * installed it at all — would make the admin sidebar (rendered on
     * EVERY admin page) throw RouteNotFoundException calling route() on a
     * name nothing registered, taking down the entire admin panel rather
     * than just hiding one link.
     *
     * Finally, an item may declare an optional 'enabled_setting' (see
     * settingAllows() below) and disappears while that setting is switched
     * off, the module-level "is this feature in use at all" answer, which
     * is a different question from whether its code is installed.
     */
    public static function groups(?User $user = null): array
    {
        $registry = static::registry();
        $settings = static::settingValues($registry);
        $permissions = app(AdminPermissions::class);

        return collect($registry)
            ->map(function (array $group) use ($user, $settings, $permissions) {
                $group['items'] = array_values(array_filter(
                    $group['items'],
                    fn (array $item) => static::userMayOpen($user, $item, $permissions)
                        && Route::has($item['route'])
                        && static::settingAllows($item, $settings)
                ));

                return $group;
            })
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values()
            ->all();
    }

    /**
     * Whether a nav item's page would open for this user. Asks the same map
     * the route middleware enforces (App\Support\AdminPermissions), so a
     * link is never shown that would answer 403. An item's own 'permission'
     * key, when set, is an extra condition on top. Null user = no filtering.
     */
    public static function userMayOpen(?User $user, array $item, ?AdminPermissions $permissions = null): bool
    {
        if ($user === null) {
            return true;
        }

        if (($item['permission'] ?? null) !== null && ! $user->hasPermission($item['permission'])) {
            return false;
        }

        return ($permissions ?? app(AdminPermissions::class))->allows($user, $item['route'], 'GET');
    }

    /**
     * The registry entry for $key IF it is currently reachable for this
     * user, otherwise null.
     *
     * "Reachable" is the whole composite answer groups() already computes:
     * the route is registered (so an extension that owns it is installed,
     * enabled and booted), the user holds the permission, and the merchant
     * has not switched the feature off. Anything outside the sidebar that
     * wants to offer a shortcut into a feature asks THIS rather than
     * assembling its own version of the test, so a feature that is hidden
     * from the menu is hidden everywhere (see the day sheet's fulfillment
     * work lines).
     *
     * @return array<string, mixed>|null
     */
    public static function visibleItem(string $key, ?User $user = null): ?array
    {
        foreach (static::groups($user) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === $key) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * An item that declares
     *
     *     'enabled_setting' => ['group' => 'courier', 'key' => 'fulfillment_enabled']
     *
     * renders only while that setting is on. Semantics are opt-OUT to match
     * every toggle of this kind in the app: a missing row (never configured)
     * means on, and only an explicit '0' hides the entry. A feature the
     * merchant has never touched must appear, or a fresh install would ship
     * with an invisible menu.
     *
     * Declared as DATA, never a closure: config/admin-nav.php has to survive
     * `php artisan config:cache`, which serializes the array (a closure there
     * is a hard failure), and this keeps the registry the single source of
     * truth for the sidebar, breadcrumbs and command palette alike instead of
     * teaching core a list of feature-specific conditions.
     *
     * @param  array<string, string|null>  $settings  "group.key" => stored value
     */
    protected static function settingAllows(array $item, array $settings): bool
    {
        $declared = $item['enabled_setting'] ?? null;

        if (! is_array($declared) || ! isset($declared['group'], $declared['key'])) {
            return true;
        }

        return ($settings[$declared['group'].'.'.$declared['key']] ?? null) !== '0';
    }

    /**
     * One query for every 'enabled_setting' the registry declares (today:
     * one), rather than a query per item.
     *
     * @param  array<int, array<string, mixed>>  $registry
     * @return array<string, string|null>
     */
    protected static function settingValues(array $registry): array
    {
        $declared = [];
        foreach ($registry as $group) {
            foreach ($group['items'] as $item) {
                $setting = $item['enabled_setting'] ?? null;
                if (is_array($setting) && isset($setting['group'], $setting['key'])) {
                    $declared[$setting['group'].'.'.$setting['key']] = $setting;
                }
            }
        }

        if ($declared === []) {
            return [];
        }

        try {
            $rows = Setting::query()
                ->where(function ($query) use ($declared) {
                    foreach ($declared as $setting) {
                        $query->orWhere(fn ($q) => $q
                            ->where('group', $setting['group'])
                            ->where('key', $setting['key']));
                    }
                })
                ->get(['group', 'key', 'value']);
        } catch (QueryException) {
            // No settings table yet (a fresh install part-way through its
            // migrations, or a boot with no database): there is nothing to
            // hide by, and the sidebar still has to render. Same fail-open
            // principle as the Route::has() guard above: a nav helper must
            // never be the thing that takes the admin panel down.
            return [];
        }

        return $rows
            ->mapWithKeys(fn (Setting $row) => [$row->group.'.'.$row->key => $row->value])
            ->all();
    }

    /** The nav item matching the current request path, for breadcrumbs/titles. */
    public static function current(): ?array
    {
        $active = static::activeItemKey(request()->path());

        if (! $active || $active['item'] === null) {
            return null;
        }

        foreach (static::registry() as $group) {
            foreach ($group['items'] as $item) {
                if (($item['key'] ?? null) === $active['item']) {
                    return $item + ['group' => $group['label']];
                }
            }
        }

        return null;
    }

    /**
     * The group label + item key matching the given request path, by
     * longest-URL-prefix match against the registry (Task 7 — replaces the
     * old routeIs('pattern') matching). Every settings/* path is represented
     * by the single 'Settings' item regardless of depth — SettingsNav owns
     * finer-grained active-state within that sub-tree (see
     * SettingsNav::activeKeyForPath()).
     *
     * @return array{group: ?string, item: ?string}|null
     */
    public static function activeItemKey(string $path): ?array
    {
        $segments = Breadcrumbs::segments($path);

        if ($segments === []) {
            return null;
        }

        $root = $segments[0];

        if ($root === 'settings') {
            foreach (static::registry() as $group) {
                foreach ($group['items'] as $item) {
                    if ($item['route'] === 'admin.settings.index') {
                        // Settings is one door in the main nav; finer-grained
                        // active-state belongs to the Settings space's own nav.
                        return [
                            'group' => $group['label'],
                            'item' => $item['key'],
                        ];
                    }
                }
            }

            return null;
        }

        // An extension's pages light the entry it put in a work group.
        if ($home = static::extensionHome($path)) {
            return ['group' => $home['group'], 'item' => $home['key']];
        }

        foreach (static::registry() as $group) {
            if ($group['label'] === null) {
                foreach ($group['items'] as $item) {
                    if (($item['key'] ?? null) === $root) {
                        return ['group' => null, 'item' => $item['key']];
                    }
                }

                continue;
            }

            if (($group['segment'] ?? null) !== $root) {
                continue;
            }

            $entityKey = $segments[1] ?? null;

            // A group's own root URL (today only /extensions, the
            // directory) belongs to its first item.
            if ($entityKey === null) {
                $first = $group['items'][0]['key'] ?? null;

                return ['group' => $group['label'], 'item' => $first];
            }

            foreach ($group['items'] as $item) {
                if (($item['key'] ?? null) === $entityKey) {
                    return ['group' => $group['label'], 'item' => $item['key']];
                }
            }

            return ['group' => $group['label'], 'item' => null];
        }

        return null;
    }

    /**
     * The work-group entry an extension's page belongs to: for a path under
     * extensions/{name}, the sidebar item that extension put outside the
     * Extensions group (Coupons in Marketing), so the
     * sidebar and the trail say where the merchant went, not where the code
     * lives. With several entries (Blog Posts, Blog Categories) the one whose
     * own address the path continues wins. Null when there is none.
     *
     * An ungrouped entry (Themes) counts too; its group is null.
     *
     * @return array{group: ?string, key: string, label: string, route: string}|null
     */
    public static function extensionHome(string $path): ?array
    {
        $segments = Breadcrumbs::segments($path);
        if (($segments[0] ?? null) !== 'extensions' || ! isset($segments[1])) {
            return null;
        }

        $current = '/'.implode('/', $segments).'/';
        $best = null;
        $bestLength = -1;

        foreach (static::registry() as $group) {
            if (($group['segment'] ?? null) === 'extensions') {
                continue;
            }
            foreach ($group['items'] as $item) {
                $ofTheme = isset($item['theme']);
                if (! $ofTheme && ($item['extension'] ?? null) !== $segments[1]) {
                    continue;
                }
                $length = 0;
                try {
                    $own = '/'.implode('/', Breadcrumbs::segments((string) parse_url(route($item['route']), PHP_URL_PATH))).'/';
                    $length = str_starts_with($current, $own) ? strlen($own) : 0;
                } catch (\Throwable) {
                    // A route that is not registered (extension switched off)
                    // still names its group; it just cannot win on address.
                }
                // A theme's entry claims only the pages under its own address
                // (its editor), wherever the theme put its routes.
                if ($ofTheme && $length === 0) {
                    continue;
                }
                // An entry core itself puts outside every group (Themes)
                // claims the pages under its own address; an extension's
                // ungrouped shortcut leaves them to the Extensions group.
                if ($group['label'] === null && ($length === 0 || ! in_array($item['key'] ?? null, self::ungroupedCoreKeys(), true))) {
                    continue;
                }
                if ($length > $bestLength) {
                    $best = $item + ['group' => $group['label']];
                    $bestLength = $length;
                }
            }
        }

        return $best;
    }

    /** @return list<string> the keys of the entries config/admin-nav.php puts outside every group */
    private static function ungroupedCoreKeys(): array
    {
        return collect(config('admin-nav', []))->where('label', null)
            ->flatMap(fn (array $group) => array_column($group['items'] ?? [], 'key'))->values()->all();
    }

    /**
     * Where an extension lives in the sidebar, as "Group > Item" when it put
     * an entry in a work group (Marketing > Coupons), or the entry's own
     * label when the entry has no group (Themes). Null otherwise.
     */
    public static function homeOf(string $extension): ?string
    {
        foreach (static::registry() as $group) {
            if (($group['segment'] ?? null) === 'extensions') {
                continue;
            }
            foreach ($group['items'] as $item) {
                if ($group['label'] === null && ! in_array($item['key'] ?? null, self::ungroupedCoreKeys(), true)) {
                    continue;
                }
                if (($item['extension'] ?? null) === $extension) {
                    return $group['label'] === null ? $item['label'] : $group['label'].' > '.$item['label'];
                }
            }
        }

        return null;
    }

    /** Flat destination list for the command palette. */
    public static function paletteEntries(?User $user = null): array
    {
        $entries = [];
        foreach (static::groups($user) as $group) {
            foreach ($group['items'] as $item) {
                $entries[] = [
                    'label' => $item['label'],
                    'url' => route($item['route']),
                    'group' => $group['label'] ?? 'General',
                    'keywords' => $item['keywords'],
                ];
            }
        }

        return $entries;
    }
}
