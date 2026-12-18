<?php

namespace App\Support;

use App\Models\User;
use App\Services\ExtensionManager;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The admin permission catalog and the route map that enforces it.
 *
 * A root is one admin area (Products, Orders, Coupons...). A user group holds each root at one
 * of three levels: None, Read or Read/Write. Read is the permission "{root}.view"; Read/Write is
 * "{root}.edit" (stored together with view). Opening a page (GET, HEAD) needs Read; any other
 * method needs Read/Write. A root that only shows things (the dashboard, reports) has Read only.
 *
 * Every admin route is checked by App\Http\Middleware\EnforceAdminPermission, which asks
 * requirementFor() what a route needs. The answer comes from, in order:
 *
 *   1. config/admin-permissions.php 'super_admin_only': writes no group may make;
 *   2. the route's own default 'permission_key' (->defaults('permission_key', 'own-password'));
 *   3. config/admin-permissions.php 'routes', core's own map;
 *   4. what enabled extensions and themes declare for their own route names.
 *
 * A route nothing maps is super admin only, so a new screen is closed until someone decides who
 * may use it.
 *
 * A map value is one of:
 *
 *   'products'       a root: GET and HEAD need products.view, anything else products.edit.
 *   'products.view'  one exact permission, whatever the method.
 *   '@admin'         any signed-in admin, whatever their group (the search box, address
 *                    lookups, old URLs that only redirect, their own profile).
 *   '@super-admin'   super admin only, said on purpose.
 *
 * Patterns use Str::is() wildcards. The most specific pattern wins: an exact name first, then
 * the longest pattern.
 *
 * Extensions and themes declare their own entries in one of two ways:
 *
 *   - extension.json: "admin_permissions": {"admin.my-module.*": "coupons"}
 *     (read while the extension is enabled);
 *   - from a service provider: AdminPermissions::map(['admin.my-theme.*' => 'themes.edit']).
 *
 * Core's own entries always win a collision, and the 'super_admin_only' list can never be
 * relaxed by a declaration: a module can say who may use its screens, not loosen core's. A
 * declared pattern must also name its own route prefix ("admin.{slug}" or "admin.{slug}.*");
 * one as broad as "admin.*" is ignored, so a package cannot open screens that are not its own,
 * including any core screen that is unmapped and so super admin only.
 */
class AdminPermissions
{
    public const ANY_ADMIN = '@admin';

    public const SUPER_ADMIN = '@super-admin';

    /** The gate for writing raw HTML, CSS or script that the storefront prints. Super admin only. */
    public const STOREFRONT_CODE = 'storefront.code';

    /** The route default that puts one route under a root (or an exact permission). */
    public const ROUTE_KEY = 'permission_key';

    public const VIEW = 'view';

    public const EDIT = 'edit';

    /** The words the user group screen shows for each level. */
    public const LEVEL_LABELS = ['none' => 'None', 'read' => 'Read', 'rw' => 'Read/Write'];

    /**
     * The sections the user group screen groups roots under, in order, named as the admin menu
     * names them.
     *
     * @var array<string, string>
     */
    public const SECTIONS = [
        'overview' => 'Overview',
        'sales' => 'Sales',
        'catalog' => 'Catalog',
        'customers' => 'Customers',
        'marketing' => 'Marketing',
        'content' => 'Content',
        'storefront' => 'Storefront',
        'extensions' => 'Extensions',
        'settings' => 'Settings',
    ];

    /**
     * Core's roots, in the order the user group screen shows them. levels is ['view'] for a root
     * that never writes, else ['view', 'edit']; group is an optional subheading in its section.
     *
     * @var array<string, array{label: string, section: string, levels: list<string>, group?: string}>
     */
    public const ROOTS = [
        'dashboard' => ['label' => 'Dashboard', 'section' => 'overview', 'levels' => ['view']],
        'reports' => ['label' => 'Reports', 'section' => 'overview', 'levels' => ['view']],

        'orders' => ['label' => 'Orders', 'section' => 'sales', 'levels' => ['view', 'edit']],
        'couriers' => ['label' => 'Couriers', 'section' => 'sales', 'levels' => ['view', 'edit']],
        'abandoned-carts' => ['label' => 'Abandoned carts', 'section' => 'sales', 'levels' => ['view', 'edit']],
        'reviews' => ['label' => 'Reviews', 'section' => 'sales', 'levels' => ['view', 'edit']],

        'products' => ['label' => 'Products', 'section' => 'catalog', 'levels' => ['view', 'edit']],
        'categories' => ['label' => 'Categories', 'section' => 'catalog', 'levels' => ['view', 'edit']],
        'brands' => ['label' => 'Brands', 'section' => 'catalog', 'levels' => ['view', 'edit']],
        'media' => ['label' => 'Media', 'section' => 'catalog', 'levels' => ['view', 'edit']],
        'tags' => ['label' => 'Tags', 'section' => 'catalog', 'levels' => ['view', 'edit']],
        'attributes' => ['label' => 'Attributes', 'section' => 'catalog', 'levels' => ['view', 'edit']],

        'customers' => ['label' => 'Customers', 'section' => 'customers', 'levels' => ['view', 'edit']],
        'customer-groups' => ['label' => 'Customer groups', 'section' => 'customers', 'levels' => ['view', 'edit']],

        'coupons' => ['label' => 'Coupons', 'section' => 'marketing', 'levels' => ['view', 'edit']],
        'email-campaigns' => ['label' => 'Email campaigns', 'section' => 'marketing', 'levels' => ['view', 'edit']],
        'stock-alerts' => ['label' => 'Stock alerts', 'section' => 'marketing', 'levels' => ['view', 'edit']],
        'seo' => ['label' => 'SEO', 'section' => 'marketing', 'levels' => ['view', 'edit']],

        'pages' => ['label' => 'Pages', 'section' => 'content', 'levels' => ['view', 'edit']],
        'blog' => ['label' => 'Blog', 'section' => 'content', 'levels' => ['view', 'edit']],

        'home-page' => ['label' => 'Home page', 'section' => 'storefront', 'levels' => ['view', 'edit']],
        'themes' => ['label' => 'Themes', 'section' => 'storefront', 'levels' => ['view', 'edit']],

        'extensions' => ['label' => 'Extensions', 'section' => 'extensions', 'levels' => ['view', 'edit']],

        'settings' => ['label' => 'Settings', 'section' => 'settings', 'levels' => ['view', 'edit'], 'group' => 'Store'],
        // Adding, changing and removing users and groups is super admin only (config
        // 'super_admin_only'), so Users offers Read alone.
        'users' => ['label' => 'Users', 'section' => 'settings', 'levels' => ['view'], 'group' => 'Access'],
        'own-password' => ['label' => 'Change own password', 'section' => 'settings', 'levels' => ['view', 'edit'], 'group' => 'Access'],
    ];

    /**
     * What the shipped roles start with. Super Admin is not listed: it bypasses every check.
     *
     * Store Manager runs the shop (orders, catalog, customers, marketing, content) and is kept
     * out of the store's configuration: settings, users, extensions and themes. Staff works
     * orders and can look products and customers up.
     *
     * @var array<string, list<string>>  role slug => roots (every level) or exact slugs
     */
    public const ROLE_DEFAULTS = [
        'store-manager' => [
            'dashboard', 'reports',
            'orders', 'couriers', 'abandoned-carts', 'reviews',
            'products', 'categories', 'brands', 'media', 'tags', 'attributes',
            'customers', 'customer-groups',
            'coupons', 'email-campaigns', 'stock-alerts', 'seo',
            'pages', 'blog', 'home-page',
            'own-password',
        ],
        'staff' => [
            'dashboard.view',
            'orders',
            'couriers.view',
            'products.view',
            'customers.view',
            'own-password',
        ],
    ];

    /**
     * Permissions of the earlier, finer catalog, read as the level that replaced them, for any
     * declaration or check that still names one.
     *
     * @var array<string, string>
     */
    private const REPLACED = [
        'media.upload' => 'media.edit',
        'customers.impersonate' => 'customers.edit',
        'extensions.upload' => self::SUPER_ADMIN,
        self::STOREFRONT_CODE => self::SUPER_ADMIN,
    ];

    /** @var array<string, string> entries registered from service providers */
    private static array $registered = [];

    /** @var array<string, string|null> requirement per "METHOD name" */
    private array $resolved = [];

    /** @var array<string, string>|null */
    private ?array $declared = null;

    /**
     * Declare permissions for an extension's or theme's own route names.
     * Call it from a service provider's register() or boot().
     *
     * @param  array<string, string>  $entries  route name pattern => map value
     */
    public static function map(array $entries): void
    {
        foreach ($entries as $pattern => $value) {
            if (static::acceptsDeclaration($pattern, $value)) {
                static::$registered[$pattern] = $value;
            }
        }

        if (app()->resolved(static::class)) {
            app(static::class)->forget();
        }
    }

    /** Drop what this instance has worked out, after the maps change. */
    public function forget(): void
    {
        $this->resolved = [];
        $this->declared = null;
    }

    /**
     * True when a package may declare this entry: a route name pattern that
     * starts with "admin." and a literal segment of its own before any
     * wildcard, and a non-empty value.
     */
    public static function acceptsDeclaration(mixed $pattern, mixed $value): bool
    {
        return is_string($pattern) && is_string($value) && $value !== ''
            && preg_match('/^admin\.[a-z0-9_-]+(\.[a-z0-9_.*-]*)?$/i', $pattern) === 1;
    }

    /** Forget registered entries. For tests. */
    public static function flushRegistered(): void
    {
        static::$registered = [];
    }

    /**
     * Every root: core's.
     *
     * @return array<string, array{label: string, section: string, levels: list<string>, group?: string}>
     */
    public static function roots(): array
    {
        return self::ROOTS;
    }

    /** Every permission slug the catalog defines. @return list<string> */
    public static function slugs(): array
    {
        $slugs = [];
        foreach (static::roots() as $root => $definition) {
            foreach ($definition['levels'] as $level) {
                $slugs[] = "{$root}.{$level}";
            }
        }

        return $slugs;
    }

    /** The name a permission row carries, e.g. "Customer groups: Read/Write". */
    public static function label(string $slug): string
    {
        [$root, $level] = static::split($slug);
        $name = static::roots()[$root]['label'] ?? Str::headline($root);

        return $name . ': ' . ($level === self::EDIT ? self::LEVEL_LABELS['rw'] : self::LEVEL_LABELS['read']);
    }

    /**
     * A slug's root and level: "settings/extension.edit" is ["settings/extension", "edit"].
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $slug): array
    {
        $dot = strrpos($slug, '.');

        return $dot === false ? [$slug, ''] : [substr($slug, 0, $dot), substr($slug, $dot + 1)];
    }

    /**
     * Permission slugs a shipped role starts with.
     *
     * @return list<string>
     */
    public static function defaultsFor(string $roleSlug): array
    {
        $roots = static::roots();
        $out = [];
        foreach (self::ROLE_DEFAULTS[$roleSlug] ?? [] as $entry) {
            if (str_contains($entry, '.')) {
                $out[] = $entry;

                continue;
            }
            foreach ($roots[$entry]['levels'] ?? [] as $level) {
                $out[] = "{$entry}.{$level}";
            }
        }

        return $out;
    }

    /**
     * True when the user may make this request. Super admins may always.
     */
    public function allows(User $user, ?string $routeName, string $method): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $required = $this->requirementFor($routeName, $method);

        return match (true) {
            $required === null, $required === self::SUPER_ADMIN => false,
            $required === self::ANY_ADMIN => true,
            default => $user->hasPermission($required),
        };
    }

    /**
     * What a route needs: a permission slug, ANY_ADMIN or SUPER_ADMIN.
     * Null means nothing maps it, which is treated as super admin only.
     */
    public function requirementFor(?string $routeName, string $method): ?string
    {
        if ($routeName === null || $routeName === '') {
            return null;
        }

        $method = strtoupper($method);
        $key = $method . ' ' . $routeName;

        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        return $this->resolved[$key] = $this->resolve($routeName, $method);
    }

    /** True when some map entry covers this route name. */
    public function isMapped(string $routeName): bool
    {
        return $this->routeKey($routeName) !== null
            || $this->match($this->coreMap(), $routeName) !== null
            || $this->match($this->declaredMap(), $routeName) !== null;
    }

    /** True when the route's writes are reserved for super admins. */
    public function isSuperAdminOnly(string $routeName, string $method): bool
    {
        if (in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return false;
        }

        foreach ((array) config('admin-permissions.super_admin_only', []) as $pattern) {
            if (Str::is($pattern, $routeName)) {
                return true;
            }
        }

        return false;
    }

    /** True when the route carries a permission_key of its own, so it is an admin route. */
    public static function routeDeclaresKey(RoutingRoute $route): bool
    {
        return is_string($route->defaults[self::ROUTE_KEY] ?? null) && $route->defaults[self::ROUTE_KEY] !== '';
    }

    private function resolve(string $routeName, string $method): ?string
    {
        if ($this->isSuperAdminOnly($routeName, $method)) {
            return self::SUPER_ADMIN;
        }

        $value = $this->routeKey($routeName)
            ?? $this->match($this->coreMap(), $routeName)
            ?? $this->match($this->declaredMap(), $routeName);

        return $value === null ? null : $this->requirementOf($value, $method);
    }

    /** A map value turned into what a request with this method needs. */
    private function requirementOf(string $value, string $method): ?string
    {
        if ($value === self::ANY_ADMIN || $value === self::SUPER_ADMIN) {
            return $value;
        }

        if (isset(self::REPLACED[$value])) {
            return self::REPLACED[$value];
        }

        $roots = static::roots();

        if (isset($roots[$value])) {
            return $this->levelOf($value, $roots[$value]['levels'], $method);
        }

        [$root, $level] = static::split($value);

        if (isset($roots[$root])) {
            // An exact slug. A level the earlier catalog had (create, delete) is Read/Write now.
            $level = $level === self::VIEW ? self::VIEW : self::EDIT;

            return in_array($level, $roots[$root]['levels'], true) ? "{$root}.{$level}" : null;
        }

        if ($level === self::VIEW || $level === self::EDIT) {
            return $value;
        }

        // A root the catalog does not know (an extension's own, from an earlier manifest): the
        // two levels, checked against whatever the table holds.
        return $this->levelOf($value, [self::VIEW, self::EDIT], $method);
    }

    /** @param  list<string>  $levels */
    private function levelOf(string $root, array $levels, string $method): ?string
    {
        $level = in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) ? self::VIEW : self::EDIT;

        return in_array($level, $levels, true) ? "{$root}.{$level}" : null;
    }

    /** The permission_key the named route carries, if any. */
    private function routeKey(string $routeName): ?string
    {
        try {
            $route = Route::getRoutes()->getByName($routeName);
        } catch (\Throwable) {
            return null;
        }

        return $route instanceof RoutingRoute && static::routeDeclaresKey($route)
            ? (string) $route->defaults[self::ROUTE_KEY]
            : null;
    }

    /** The best entry for a name: exact first, then the longest pattern. */
    private function match(array $map, string $routeName): ?string
    {
        if (isset($map[$routeName]) && ! str_contains($routeName, '*')) {
            return $map[$routeName];
        }

        $best = null;
        $bestLength = -1;

        foreach ($map as $pattern => $value) {
            if (! str_contains($pattern, '*') || ! Str::is($pattern, $routeName)) {
                continue;
            }
            if (strlen($pattern) > $bestLength) {
                $best = $value;
                $bestLength = strlen($pattern);
            }
        }

        return $best;
    }

    /** @return array<string, string> */
    private function coreMap(): array
    {
        return (array) config('admin-permissions.routes', []);
    }

    /**
     * Entries from enabled extensions' manifests and from providers.
     *
     * @return array<string, string>
     */
    private function declaredMap(): array
    {
        if ($this->declared !== null) {
            return $this->declared;
        }

        $map = [];

        try {
            $manager = app(ExtensionManager::class);
            foreach ($manager->discovered() as $name => $manifest) {
                if (! is_array($manifest['admin_permissions'] ?? null) || $manager->state((string) $name) !== 'enabled') {
                    continue;
                }
                foreach ($manifest['admin_permissions'] as $pattern => $value) {
                    if (static::acceptsDeclaration($pattern, $value)) {
                        $map[$pattern] = $value;
                    }
                }
            }
        } catch (\Throwable) {
            // No registry yet (a fresh install mid-migration): nothing is
            // declared, and an unmapped route stays super admin only.
        }

        return $this->declared = $map + static::$registered;
    }
}
