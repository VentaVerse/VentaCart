<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The API's endpoints and its keys page are part of the store itself, no
 * longer the erp-sync extension, whose folder is gone. A store that had it
 * installed keeps a registry row naming a package that no longer exists, so
 * the row goes. The API answers either way: nothing reads this row now.
 *
 * Safe on a fresh install (no row, nothing to do) and on any store, with or
 * without the row, however often it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('extensions')) {
            return;
        }

        $removed = DB::table('extensions')->where('name', 'erp-sync')->delete();

        if (Schema::hasTable('scheduled_tasks') && Schema::hasColumn('scheduled_tasks', 'extension')) {
            DB::table('scheduled_tasks')->where('extension', 'erp-sync')->delete();
        }

        if ($removed > 0) {
            Cache::forget(\App\Services\ExtensionManager::REGISTRY_CACHE_KEY);
        }
    }

    public function down(): void
    {
        // The extension no longer exists, so there is no row to put back.
    }
};
