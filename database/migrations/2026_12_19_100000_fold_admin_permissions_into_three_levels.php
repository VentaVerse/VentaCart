<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin permissions become three levels per area: None, Read ("{root}.view") and Read/Write
 * ("{root}.edit"). Every group keeps the reach it had:
 *
 *   - view stays view; create, edit and delete become edit (for an extension's own areas too);
 *   - adding media files becomes Media Read/Write, signing in as a customer Customers Read/Write;
 *   - the one Marketing area becomes Coupons, Email campaigns, Stock alerts, SEO and Abandoned
 *     carts, each at the level Marketing had;
 *   - Change own password is a new area, and every group gets it at Read/Write, as every admin
 *     could change their own password before;
 *   - uploading a package is no longer a permission (only the top role may), and Users offers
 *     Read alone, since changing users is the top role's alone.
 *
 * The rows nothing asks for any more are removed, with their grants. The top role's visible name
 * becomes Administrator, unless the store renamed it.
 *
 * Safe on a fresh install (no groups yet: only the rows nothing asks for go, and the seeder makes
 * the catalog and grants the shipped groups) and safe to run again: a grant or row already there is left alone. The catalog is
 * written out here rather than read from App\Support\AdminPermissions, so this does the same
 * thing whenever it runs.
 */
return new class extends Migration
{
    /** root => [name, levels] */
    private const ROOTS = [
        'dashboard' => ['Dashboard', ['view']],
        'reports' => ['Reports', ['view']],
        'orders' => ['Orders', ['view', 'edit']],
        'couriers' => ['Couriers', ['view', 'edit']],
        'abandoned-carts' => ['Abandoned carts', ['view', 'edit']],
        'reviews' => ['Reviews', ['view', 'edit']],
        'products' => ['Products', ['view', 'edit']],
        'categories' => ['Categories', ['view', 'edit']],
        'brands' => ['Brands', ['view', 'edit']],
        'media' => ['Media', ['view', 'edit']],
        'tags' => ['Tags', ['view', 'edit']],
        'attributes' => ['Attributes', ['view', 'edit']],
        'customers' => ['Customers', ['view', 'edit']],
        'customer-groups' => ['Customer groups', ['view', 'edit']],
        'coupons' => ['Coupons', ['view', 'edit']],
        'email-campaigns' => ['Email campaigns', ['view', 'edit']],
        'stock-alerts' => ['Stock alerts', ['view', 'edit']],
        'seo' => ['SEO', ['view', 'edit']],
        'pages' => ['Pages', ['view', 'edit']],
        'blog' => ['Blog', ['view', 'edit']],
        'home-page' => ['Home page', ['view', 'edit']],
        'themes' => ['Themes', ['view', 'edit']],
        'extensions' => ['Extensions', ['view', 'edit']],
        'settings' => ['Settings', ['view', 'edit']],
        'users' => ['Users', ['view']],
        'own-password' => ['Change own password', ['view', 'edit']],
    ];

    /** The pages the one Marketing area covered, each an area of its own now. */
    private const MARKETING = ['coupons', 'email-campaigns', 'stock-alerts', 'seo', 'abandoned-carts'];

    /** Earlier permissions that fold into a level of another slug. Null: no longer a permission. */
    private const FOLDED = [
        'media.upload' => 'media.edit',
        'customers.impersonate' => 'customers.edit',
        'extensions.upload' => null,
    ];

    private const LEVEL_NAMES = ['view' => 'Read', 'edit' => 'Read/Write'];

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('role_permission')) {
            return;
        }

        DB::transaction(function () {
            $ids = $this->catalogRows();

            foreach (DB::table('roles')->pluck('id') as $roleId) {
                $held = DB::table('role_permission')
                    ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
                    ->where('role_permission.role_id', $roleId)
                    ->pluck('permissions.slug')
                    ->all();

                $grant = ['own-password.view', 'own-password.edit'];
                foreach ($held as $slug) {
                    array_push($grant, ...$this->carriedOver((string) $slug));
                }

                foreach (array_unique($grant) as $slug) {
                    $ids[$slug] ??= $this->row($slug);
                    $this->grant((int) $roleId, $ids[$slug]);
                }
            }

            $superAdmin = DB::table('roles')->where('slug', 'super-admin')->value('id');
            if ($superAdmin !== null) {
                foreach ($ids as $id) {
                    $this->grant((int) $superAdmin, $id);
                }
                DB::table('roles')->where('id', $superAdmin)->where('name', 'Super Admin')
                    ->update(['name' => 'Administrator', 'updated_at' => now()]);
            }

            $obsolete = DB::table('permissions')->pluck('slug', 'id')
                ->filter(fn ($slug) => $this->isObsolete((string) $slug))
                ->keys()
                ->all();
            if ($obsolete !== []) {
                DB::table('role_permission')->whereIn('permission_id', $obsolete)->delete();
                DB::table('permissions')->whereIn('id', $obsolete)->delete();
            }
        });
    }

    /**
     * Folded levels cannot be split back into the permissions they came from, and going back
     * would take access away from groups that had it, so this is left as it is.
     */
    public function down(): void
    {
    }

    /**
     * The catalog's rows the store has, their names brought to the new wording. A missing row is
     * made only when some group is granted it; the seeder makes the rest, as on a fresh install.
     *
     * @return array<string, int>  slug => id
     */
    private function catalogRows(): array
    {
        $ids = [];
        foreach (self::ROOTS as $root => [$name, $levels]) {
            foreach ($levels as $level) {
                $slug = "{$root}.{$level}";
                if (DB::table('permissions')->where('slug', $slug)->exists()) {
                    $ids[$slug] = $this->row($slug, "{$name}: " . self::LEVEL_NAMES[$level], $root);
                }
            }
        }

        return $ids;
    }

    /** The id of a permission row, made when missing. */
    private function row(string $slug, ?string $name = null, ?string $group = null): int
    {
        [$root, $level] = $this->split($slug);
        $name ??= isset(self::ROOTS[$root])
            ? self::ROOTS[$root][0] . ': ' . (self::LEVEL_NAMES[$level] ?? ucfirst($level))
            : ucfirst(str_replace(['-', '_', '/'], ' ', $root)) . ': ' . (self::LEVEL_NAMES[$level] ?? ucfirst($level));
        $group ??= $root;

        $id = DB::table('permissions')->where('slug', $slug)->value('id');
        if ($id !== null) {
            DB::table('permissions')->where('id', $id)->update(['name' => $name, 'group' => $group, 'updated_at' => now()]);

            return (int) $id;
        }

        return (int) DB::table('permissions')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'group' => $group,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * What one held permission becomes.
     *
     * @return list<string>
     */
    private function carriedOver(string $slug): array
    {
        if (array_key_exists($slug, self::FOLDED)) {
            return self::FOLDED[$slug] === null ? [] : [self::FOLDED[$slug]];
        }

        [$root, $level] = $this->split($slug);
        $level = match ($level) {
            'view' => 'view',
            'create', 'edit', 'delete' => 'edit',
            default => null,
        };
        if ($level === null) {
            return [];
        }

        $roots = $root === 'marketing' ? self::MARKETING : [$root];
        $out = [];
        foreach ($roots as $each) {
            $levels = self::ROOTS[$each][1] ?? ['view', 'edit'];
            if (in_array($level, $levels, true)) {
                $out[] = "{$each}.{$level}";
            }
        }

        return $out;
    }

    /** A row nothing asks for once areas have three levels. */
    private function isObsolete(string $slug): bool
    {
        if (array_key_exists($slug, self::FOLDED)) {
            return true;
        }

        [$root, $level] = $this->split($slug);

        return $root === 'marketing'
            || in_array($level, ['create', 'delete'], true)
            || (isset(self::ROOTS[$root]) && ! in_array($level, self::ROOTS[$root][1], true));
    }

    private function grant(int $roleId, int $permissionId): void
    {
        DB::table('role_permission')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
    }

    /** @return array{0: string, 1: string} */
    private function split(string $slug): array
    {
        $dot = strrpos($slug, '.');

        return $dot === false ? [$slug, ''] : [substr($slug, 0, $dot), substr($slug, $dot + 1)];
    }
};
