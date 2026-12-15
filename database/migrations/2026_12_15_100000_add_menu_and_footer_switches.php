<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The store menu and the footer links are switches on the records they
 * point at: "Show in the store menu" on a category, "Show in the store
 * footer" on an information page. Every theme builds its menu and footer
 * from them.
 *
 * A store that arranged its menus by hand keeps them: each enabled category
 * item of the main menu switches its category on, and each page item of the
 * footer menu switches its page on. The menu rows themselves are left in
 * place, so a theme can still import a hand-made menu.
 *
 * Safe on a fresh install (no menus, nothing to carry over) and safe to run
 * again: columns are only added when missing, and carrying over only ever
 * switches a record on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories') && ! Schema::hasColumn('categories', 'show_in_menu')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->boolean('show_in_menu')->default(false)->after('is_active');
            });
        }

        if (Schema::hasTable('pages') && ! Schema::hasColumn('pages', 'show_in_footer')) {
            Schema::table('pages', function (Blueprint $table) {
                $table->boolean('show_in_footer')->default(false)->after('is_active');
            });
        }

        if (! Schema::hasTable('nav_menus') || ! Schema::hasTable('nav_menu_items')) {
            return;
        }

        $this->carryOver('main', 'category', 'category_id', 'categories', 'show_in_menu', enabledOnly: true);
        $this->carryOver('footer', 'page', 'page_id', 'pages', 'show_in_footer', enabledOnly: false);
    }

    public function down(): void
    {
        if (Schema::hasColumn('categories', 'show_in_menu')) {
            Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('show_in_menu'));
        }

        if (Schema::hasColumn('pages', 'show_in_footer')) {
            Schema::table('pages', fn (Blueprint $table) => $table->dropColumn('show_in_footer'));
        }
    }

    /** Switch on every record a menu's items of one type point at. */
    private function carryOver(string $menuKey, string $type, string $foreignKey, string $table, string $column, bool $enabledOnly): void
    {
        if (! Schema::hasColumn('nav_menu_items', $foreignKey)) {
            return;
        }

        $menuId = DB::table('nav_menus')->where('key', $menuKey)->value('id');
        if ($menuId === null) {
            return;
        }

        $ids = DB::table('nav_menu_items')
            ->where('menu_id', $menuId)
            ->where('type', $type)
            ->whereNotNull($foreignKey)
            ->when($enabledOnly, fn ($q) => $q->where('is_enabled', true))
            ->pluck($foreignKey)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table($table)->whereIn('id', $chunk)->update([$column => true]);
        }
    }
};
