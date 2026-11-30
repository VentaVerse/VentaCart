<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adding files to the media library is the permission media.upload; making a folder is
 * media.edit, since it arranges the library and uploads nothing. Every role that held
 * media.create keeps the same reach under the new slug.
 *
 * The permission row is renamed in place, so its grants follow it. Where media.upload already
 * exists (a seeder ran first), the grants move to it and media.create goes. Safe on a fresh
 * install (no permissions yet) and safe to run again. The slugs are written out here rather
 * than read from App\Support\AdminPermissions, so this does the same thing whenever it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('media.create', 'media.upload', 'Upload Media');
    }

    public function down(): void
    {
        $this->rename('media.upload', 'media.create', 'Create Media');
    }

    private function rename(string $from, string $to, string $name): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $old = DB::table('permissions')->where('slug', $from)->value('id');
        if ($old === null) {
            return;
        }

        DB::transaction(function () use ($old, $to, $name) {
            $new = DB::table('permissions')->where('slug', $to)->value('id');
            if ($new === null) {
                DB::table('permissions')->where('id', $old)->update(['slug' => $to, 'name' => $name, 'updated_at' => now()]);

                return;
            }

            $held = DB::table('role_permission')->where('permission_id', $new)->pluck('role_id')->all();
            $rows = DB::table('role_permission')->where('permission_id', $old)->whereNotIn('role_id', $held)->pluck('role_id')
                ->map(fn ($role): array => ['role_id' => $role, 'permission_id' => $new])->all();
            if ($rows !== []) {
                DB::table('role_permission')->insert($rows);
            }
            DB::table('role_permission')->where('permission_id', $old)->delete();
            DB::table('permissions')->where('id', $old)->delete();
        });
    }
};
