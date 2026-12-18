<?php

namespace App\Support;

use App\Services\ExtensionManager;
use Illuminate\Support\Str;

/**
 * What enabled extensions and themes declare about their own admin screens: their roots, the
 * sections those roots sit under, and which routes and controllers belong to each. Read from the
 * "permissions" block of an extension's extension.json or a theme's theme.json:
 *
 *   "permissions": {
 *     "sections": { "loyalty": { "label": "Loyalty", "priority": 100 } },
 *     "roots": [
 *       { "key": "points", "label": "Points", "section": "loyalty",
 *         "route": "admin.loyalty.points.index", "controllers": ["PointsController"] },
 *       { "key": "report", "label": "Points report", "section": "loyalty", "levels": ["view"],
 *         "routes": ["admin.loyalty.report", "admin.loyalty.report.*"] },
 *       { "key": "extensions", "routes": ["admin.loyalty.settings"] }
 *     ],
 *     "aliases": { "points_ledger": "points" }
 *   }
 *
 *   - A short key becomes "{package}/{key}" ("loyalty/points"); a key with a "/" is used as
 *     written. A root with no label joins an existing root instead of making one: a core root
 *     by its own key ("extensions"), or another root by its full or short key.
 *   - levels is ["view"] for a root that only reads; it defaults to ["view", "edit"] ("manage"
 *     is read as "edit").
 *   - route is the root's main page; routes are route name patterns ("admin.{own prefix}..."
 *     only); controllers are class names, short ones inside the package's own namespace.
 *   - aliases map a key the package used before to the one it uses now, so a route default or
 *     a stored grant that names the old key keeps working.
 *
 * A package with no block gets one root of its own, "{package}/all", labeled with its name,
 * covering every admin route its own controllers serve that nothing else maps. It is listed only
 * while it covers a route, so a package whose screens core already maps adds no empty row.
 *
 * "admin_permissions" (a map of route name pattern => root) is still read, as a deprecated
 * alias of the block; a root it names that no longer exists falls to the package's own root.
 */
class PackagePermissions
{
    /** The root a package without a block gets: "{package}/all". */
    public const OWN_ROOT = 'all';

    private const KEY_PATTERN = '/^[a-z0-9][a-z0-9_\-\/]*$/i';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $built = null;

    public function forget(): void
    {
        $this->built = null;
    }

    /**
     * Sections packages declare, id => [label, priority].
     *
     * @return array<string, array{label: string, priority: int}>
     */
    public function sections(): array
    {
        return $this->build()['sections'];
    }

    /**
     * Roots packages declare, plus each block-less package's own root.
     *
     * @return array<string, array{label: string, section: string, levels: list<string>, group: ?string, route: ?string, package: string, own: bool}>
     */
    public function roots(): array
    {
        return $this->build()['roots'];
    }

    /** @return array<string, string> route name pattern => root key or slug */
    public function routes(): array
    {
        return $this->build()['routes'];
    }

    /** @return array<string, string> old key => key */
    public function aliases(): array
    {
        return $this->build()['aliases'];
    }

    /**
     * The root a controller class belongs to: one a block names, else the own root of the
     * block-less package whose namespace holds it.
     */
    public function rootForController(?string $class): ?string
    {
        if ($class === null || $class === '') {
            return null;
        }
        $class = ltrim($class, '\\');

        $best = null;
        $bestLength = -1;
        foreach ($this->build()['controllers'] as $name => $root) {
            $matches = match (true) {
                str_contains($name, '*') => str_starts_with($class, Str::before($name, '*'))
                    && str_ends_with($class, Str::after($name, '*')),
                str_ends_with($name, '\\') => str_starts_with($class, $name),
                default => $class === $name,
            };
            if ($matches && strlen($name) > $bestLength) {
                $best = $root;
                $bestLength = strlen($name);
            }
        }
        if ($best !== null) {
            return $best;
        }

        foreach ($this->build()['own'] as $namespace => $root) {
            if (str_starts_with($class, $namespace)) {
                return $root;
            }
        }

        return null;
    }

    /**
     * The packages whose declarations apply now: enabled extensions, and installed themes
     * that are switched on (a theme's editor boots while it is installed).
     *
     * @return array<string, array<string, mixed>>  package id => manifest
     */
    public function packages(): array
    {
        try {
            $manager = app(ExtensionManager::class);
            $out = [];
            foreach ($manager->discovered() as $name => $manifest) {
                if ($manager->permissionsApply((string) $name)) {
                    $out[static::idOf($manifest)] = $manifest;
                }
            }

            return $out;
        } catch (\Throwable) {
            // No registry yet (a fresh install mid-migration): nothing is declared.
            return [];
        }
    }

    /** The id a package's keys start with: an extension's name, a theme's folder. */
    public static function idOf(array $manifest): string
    {
        return (string) (($manifest['type'] ?? null) === 'theme' && isset($manifest['theme'])
            ? $manifest['theme']
            : $manifest['name']);
    }

    /** "points" from "loyalty" is "loyalty/points"; a key with "/" stays as it is. */
    public static function keyFor(string $package, string $key): string
    {
        return str_contains($key, '/') ? $key : $package . '/' . $key;
    }

    /** @return array<string, mixed> */
    private function build(): array
    {
        if ($this->built !== null) {
            return $this->built;
        }

        $sections = [];
        $roots = [];
        $routes = [];
        $controllers = [];
        $own = [];
        $aliases = [];
        $joins = [];

        $packages = $this->packages();

        foreach ($packages as $id => $manifest) {
            $block = $manifest['permissions'] ?? null;
            $legacy = $manifest['admin_permissions'] ?? null;
            $namespace = static::namespaceOf($manifest);
            $title = (string) ($manifest['title'] ?? Str::headline($id));

            if (! is_array($block)) {
                // No block: one root of its own, covering its controllers nothing else maps.
                $key = static::keyFor($id, self::OWN_ROOT);
                $roots[$key] = [
                    'label' => $title,
                    'section' => $id,
                    'levels' => [AdminPermissions::VIEW, AdminPermissions::EDIT],
                    'group' => null,
                    'route' => $this->firstNavRoute($manifest),
                    'package' => $id,
                    'own' => true,
                ];
                $sections[$id] ??= ['label' => $title, 'priority' => 500];
                if ($namespace !== null) {
                    $own[$namespace] = $key;
                }

                foreach (is_array($legacy) ? $legacy : [] as $pattern => $value) {
                    if (AdminPermissions::acceptsDeclaration($pattern, $value)) {
                        $routes[$pattern] = ['value' => $value, 'fallback' => $key];
                    }
                }

                continue;
            }

            foreach ((array) ($block['sections'] ?? []) as $sectionId => $section) {
                if (is_string($sectionId) && is_array($section) && is_string($section['label'] ?? null)) {
                    $sections[$sectionId] ??= ['label' => $section['label'], 'priority' => (int) ($section['priority'] ?? 500)];
                }
            }

            foreach ((array) ($block['roots'] ?? []) as $root) {
                if (! is_array($root) || ! is_string($root['key'] ?? null) || preg_match(self::KEY_PATTERN, $root['key']) !== 1) {
                    continue;
                }

                $patterns = array_values(array_filter(
                    [...(array) ($root['routes'] ?? []), ...(is_string($root['route'] ?? null) ? [$root['route']] : [])],
                    fn ($pattern) => AdminPermissions::acceptsDeclaration($pattern, 'x')
                ));
                $classes = array_values(array_filter(array_map(
                    fn ($class) => is_string($class) ? static::controllerName($class, $namespace) : null,
                    (array) ($root['controllers'] ?? [])
                )));

                if (! is_string($root['label'] ?? null) || $root['label'] === '') {
                    $joins[] = ['package' => $id, 'key' => $root['key'], 'routes' => $patterns, 'controllers' => $classes];

                    continue;
                }

                $key = static::keyFor($id, $root['key']);
                $levels = array_values(array_unique(array_filter(array_map(
                    fn ($level) => $level === 'manage' ? AdminPermissions::EDIT : $level,
                    (array) ($root['levels'] ?? [AdminPermissions::VIEW, AdminPermissions::EDIT])
                ), fn ($level) => in_array($level, [AdminPermissions::VIEW, AdminPermissions::EDIT], true))));
                if (! in_array(AdminPermissions::VIEW, $levels, true)) {
                    array_unshift($levels, AdminPermissions::VIEW);
                }

                $section = is_string($root['section'] ?? null) ? $root['section'] : $id;
                $sections[$section] ??= ['label' => $title, 'priority' => 500];

                $roots[$key] = [
                    'label' => $root['label'],
                    'section' => $section,
                    'levels' => $levels,
                    'group' => is_string($root['group'] ?? null) ? $root['group'] : null,
                    'route' => is_string($root['route'] ?? null) ? $root['route'] : null,
                    'package' => $id,
                    'own' => false,
                ];
                foreach ($patterns as $pattern) {
                    $routes[$pattern] = ['value' => $key, 'fallback' => null];
                }
                foreach ($classes as $class) {
                    $controllers[$class] = $key;
                }
            }

            foreach ((array) ($block['aliases'] ?? []) as $old => $new) {
                if (is_string($old) && is_string($new)) {
                    $aliases[static::keyFor($id, $old)] = static::keyFor($id, $new);
                }
            }
        }

        // A root with no label joins one that exists: core's by its own key, else a package's.
        $core = AdminPermissions::ROOTS;
        foreach ($joins as $join) {
            $key = isset($core[$join['key']]) ? $join['key'] : static::keyFor($join['package'], $join['key']);
            if (! isset($core[$key]) && ! isset($roots[$key])) {
                continue;
            }
            foreach ($join['routes'] as $pattern) {
                $routes[$pattern] ??= ['value' => $key, 'fallback' => null];
            }
            foreach ($join['controllers'] as $class) {
                $controllers[$class] ??= $key;
            }
        }

        // An earlier manifest's value that names no root any more falls to the package's own.
        $known = fn (string $value): bool => str_starts_with($value, '@')
            || isset($core[AdminPermissions::split($value)[0]]) || isset($core[$value])
            || isset($roots[$value]) || isset($roots[AdminPermissions::split($value)[0]])
            || in_array($value, ['media.upload', 'customers.impersonate', 'extensions.upload', AdminPermissions::STOREFRONT_CODE], true);
        $map = [];
        foreach ($routes as $pattern => $entry) {
            $map[$pattern] = $entry['fallback'] !== null && ! $known($entry['value']) ? $entry['fallback'] : $entry['value'];
        }

        uasort($sections, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        return $this->built = [
            'sections' => $sections,
            'roots' => $roots,
            'routes' => $map,
            'controllers' => $controllers,
            'own' => $own,
            'aliases' => $aliases,
        ];
    }

    /** The namespace a package's classes live in, from its provider, with a trailing "\". */
    private static function namespaceOf(array $manifest): ?string
    {
        $provider = $manifest['provider'] ?? null;
        if (! is_string($provider) || ! str_contains($provider, '\\')) {
            return null;
        }

        return ltrim(Str::beforeLast($provider, '\\'), '\\') . '\\';
    }

    /**
     * A controller as a root names it: a short name is any class of that name in the package's
     * own namespace; a name with "\" is used as written, and one ending in "\" is a whole
     * namespace. Either must sit inside the package's own namespace.
     */
    private static function controllerName(string $class, ?string $namespace): ?string
    {
        if ($namespace === null) {
            return null;
        }

        $class = ltrim($class, '\\');
        if (! str_contains($class, '\\')) {
            return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $class) === 1 ? $namespace . '*\\' . $class : null;
        }

        return str_starts_with($class, $namespace) ? $class : null;
    }

    private function firstNavRoute(array $manifest): ?string
    {
        foreach ((array) ($manifest['admin_nav'] ?? []) as $entry) {
            if (is_array($entry) && is_string($entry['route'] ?? null)) {
                return $entry['route'];
            }
        }

        return is_string($manifest['configure_route'] ?? null) ? $manifest['configure_route'] : null;
    }
}
