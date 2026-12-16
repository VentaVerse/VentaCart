<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The menu builder is gone and the home page list is a screen of its own, so its four
 * permissions, menus.*, become home-page.*. Every role that arranged the store's menus keeps
 * the same reach over its home page, and the screen can be granted to the others.
 *
 * Each row is renamed in place, so its grants follow it. Where home-page.* already exists (a
 * seeder ran first), the grants move to it and menus.* goes. Safe on a fresh install (no
 * permissions, or none granted yet) and safe to run again. The slugs are written out here
 * rather than read from App\Support\AdminPermissions, so this does the same thing whenever it
 * runs.
 */
return new class extends Migration
{
    private const ACTIONS = ['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'];

    public function up(): void
    {
        foreach (self::ACTIONS as $action => $label) {
            $this->rename("menus.{$action}", "home-page.{$action}", "{$label} Home Page", 'home-page');
        }
    }

    public function down(): void
    {
        foreach (self::ACTIONS as $action => $label) {
            $this->rename("home-page.{$action}", "menus.{$action}", "{$label} Menus", 'menus');
        }
    }

    private function rename(string $from, string $to, string $name, string $group): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $old = DB::table('permissions')->where('slug', $from)->value('id');
        if ($old === null) {
            return;
        }

        DB::transaction(function () use ($old, $to, $name, $group) {
            $new = DB::table('permissions')->where('slug', $to)->value('id');
            if ($new === null) {
                DB::table('permissions')->where('id', $old)->update(['slug' => $to, 'name' => $name, 'group' => $group, 'updated_at' => now()]);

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
