<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the permission rows of package roots (App\Support\PackagePermissions) in the table:
 * a Read and, where the root writes, a Read/Write row for each, granted to the top role. A key
 * a package renamed (its aliases) hands its grants to the new key. Run when a package is
 * installed or enabled and on each signed-in admin request (EnforceAdminPermission);
 * uninstalling a package removes its rows with their grants.
 *
 * The per-request run compares a fingerprint of the enabled packages' declarations with the one
 * it last synced, so a request pays one cache read unless a package changed.
 */
class PackagePermissionRows
{
    private const FINGERPRINT_KEY = 'admin-permissions.package-rows';

    /** Sync when the enabled packages' declarations changed since the last sync. */
    public static function syncIfChanged(): void
    {
        try {
            $fingerprint = static::fingerprint();
            if (Cache::get(self::FINGERPRINT_KEY) === $fingerprint) {
                return;
            }
            static::sync();
            Cache::forever(self::FINGERPRINT_KEY, $fingerprint);
        } catch (\Throwable $e) {
            // A missing table (mid-install) or a cache outage must never take a request down;
            // the next request tries again.
            report($e);
        }
    }

    /** Make the rows every package root needs, grant them to the top role, follow aliases. */
    public static function sync(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissions = app(AdminPermissions::class);
        $permissions->forget();
        $catalog = $permissions->catalog();
        $aliases = app(PackagePermissions::class)->aliases();

        DB::transaction(function () use ($catalog, $aliases) {
            foreach ($aliases as $old => $new) {
                foreach ([AdminPermissions::VIEW, AdminPermissions::EDIT] as $level) {
                    static::moveGrants("{$old}.{$level}", "{$new}.{$level}");
                }
            }

            $ids = [];
            foreach ($catalog as $key => $root) {
                if (! isset($root['package'])) {
                    continue;
                }
                foreach ($root['levels'] as $level) {
                    $slug = "{$key}.{$level}";
                    $ids[] = Permission::firstOrCreate(['slug' => $slug], ['name' => AdminPermissions::label($slug), 'group' => $key])->id;
                }
            }

            $top = Role::where('slug', Role::SUPER_ADMIN)->first();
            if ($top !== null && $ids !== []) {
                $top->permissions()->syncWithoutDetaching($ids);
            }
        });
    }

    /** Remove a package's own rows ("{package}/..."), and every grant of them. */
    public static function remove(string $package): void
    {
        if ($package === '' || ! Schema::hasTable('permissions')) {
            return;
        }

        $ids = Permission::where('slug', 'like', addcslashes($package, '%_\\') . '/%')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('role_permission')->whereIn('permission_id', $ids)->delete();
            Permission::whereIn('id', $ids)->delete();
        }
        static::stale();
    }

    /** Forget the last sync, so the next request syncs again. */
    public static function stale(): void
    {
        try {
            Cache::forget(self::FINGERPRINT_KEY);
        } catch (\Throwable) {
            // The next fingerprint check finds no match either way.
        }
    }

    private static function fingerprint(): string
    {
        $parts = [];
        foreach (app(PackagePermissions::class)->packages() as $id => $manifest) {
            $parts[$id] = [$manifest['version'] ?? null, $manifest['permissions'] ?? null, $manifest['admin_permissions'] ?? null];
        }
        ksort($parts);

        return md5((string) json_encode($parts));
    }

    /** Hand every grant of one slug to another, then drop the old row. */
    private static function moveGrants(string $from, string $to): void
    {
        $old = Permission::where('slug', $from)->value('id');
        if ($old === null) {
            return;
        }

        $new = Permission::firstOrCreate(['slug' => $to], ['name' => AdminPermissions::label($to), 'group' => AdminPermissions::split($to)[0]])->id;
        foreach (DB::table('role_permission')->where('permission_id', $old)->pluck('role_id') as $role) {
            DB::table('role_permission')->insertOrIgnore(['role_id' => $role, 'permission_id' => $new]);
        }
        DB::table('role_permission')->where('permission_id', $old)->delete();
        Permission::whereKey($old)->delete();
    }
}
