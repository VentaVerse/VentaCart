<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

class SettingsNav
{
    /**
     * Groups with items the given user may see, by the same permission map
     * the routes enforce (see AdminNav::userMayOpen()). Null user = no
     * filtering.
     *
     * Also drops any item whose named route isn't currently registered —
     * same reasoning as App\Support\AdminNav::groups(): the Fulfillment hub
     * card points at an extension-provided route (admin.fulfillment.settings)
     * that only exists while courier-fulfillment is installed AND enabled,
     * and the Settings hub/sub-sidebar renders every group's items via
     * route($item['route']) unconditionally.
     */
    public static function groups(?User $user = null): array
    {
        $permissions = app(AdminPermissions::class);

        $groups = collect(config('admin-settings-nav'))
            ->map(function (array $group) use ($user, $permissions) {
                $group['items'] = array_values(array_filter(
                    $group['items'],
                    fn (array $item) => AdminNav::userMayOpen($user, $item, $permissions)
                        && Route::has($item['route'])
                ));

                return $group;
            })
            ->filter(fn (array $group) => $group['items'] !== [])
            ->values();

        // Rows kept elsewhere only point out of Settings. Someone who may
        // open no setting of its own has no settings list at all.
        $ownSettings = $groups->contains(fn (array $group) => collect($group['items'])
            ->contains(fn (array $item) => empty($item['elsewhere'])));

        return $ownSettings ? $groups->all() : [];
    }

    /** Item by key, with its group label attached. */
    public static function find(string $key): ?array
    {
        foreach (config('admin-settings-nav') as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === $key) {
                    return $item + ['group' => $group['label']];
                }
            }
        }

        return null;
    }

    /** Resolve an item's URL (section pages carry a route parameter). */
    public static function url(array $item): string
    {
        return $item['section'] !== null
            ? route($item['route'], $item['section'])
            : route($item['route']);
    }

    /**
     * The settings item key that should highlight as active for a given
     * request path. Item keys equal their URL segment (settings/{key}).
     * Extension pages live at extensions/{name} and answer to the main
     * nav's Extensions group, not this space.
     */
    public static function activeKeyForPath(string $path): ?string
    {
        $segments = Breadcrumbs::segments($path);

        if (($segments[0] ?? null) !== 'settings') {
            return null;
        }

        return $segments[1] ?? null;
    }

    /**
     * The groups in the shape the UI kit's settings shell takes: each item
     * with its url, its keywords, whether it is the current page, and for
     * an item kept in another part of the admin the note naming where.
     *
     * @return list<array{label: string, items: list<array<string, mixed>>}>
     */
    public static function shellGroups(?User $user, ?string $currentKey): array
    {
        return array_map(fn (array $group) => [
            'label' => $group['label'],
            'items' => array_map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'line' => $item['line'],
                'icon' => $item['icon'],
                'keywords' => $item['keywords'] ?? [],
                'url' => static::url($item),
                'current' => $currentKey !== null && $item['key'] === $currentKey,
                'elsewhere' => $item['elsewhere'] ?? null,
            ], $group['items']),
        ], static::groups($user));
    }

    /** Flat entries for the command palette, namespaced under "Settings". */
    public static function paletteEntries(?User $user = null): array
    {
        $entries = [];
        foreach (static::groups($user) as $group) {
            foreach ($group['items'] as $item) {
                // Kept elsewhere: the palette finds it under its own area.
                if (isset($item['elsewhere'])) {
                    continue;
                }
                $entries[] = [
                    'label' => 'Settings: ' . $item['label'],
                    'url' => static::url($item),
                    'group' => 'Settings',
                    'keywords' => $item['keywords'],
                ];
            }
        }

        return $entries;
    }
}
