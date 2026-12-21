<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\Store;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The API is part of the store now, so the registry row of the erp-sync extension goes. The
 * migration must be safe on a store that had the row, on one that never did, and when it runs
 * again; and the API answers either way.
 */
class RemoveErpSyncExtensionRowMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_21_100000_remove_the_erp_sync_extension_row.php');
        $migration->up();
    }

    private function addRow(): void
    {
        DB::table('extensions')->insert([
            'name' => 'erp-sync', 'version' => '1.0.0', 'enabled' => true,
            'installed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_store_that_had_the_extension_loses_only_its_row(): void
    {
        $this->addRow();
        app(ExtensionManager::class)->install('blog');

        $this->migrate();

        $this->assertFalse(DB::table('extensions')->where('name', 'erp-sync')->exists());
        $this->assertTrue(DB::table('extensions')->where('name', 'blog')->exists());
    }

    public function test_a_store_without_the_row_is_left_alone_and_a_second_run_changes_nothing(): void
    {
        app(ExtensionManager::class)->install('blog');
        $before = DB::table('extensions')->pluck('name')->all();

        $this->migrate();
        $this->migrate();

        $this->assertSame($before, DB::table('extensions')->pluck('name')->all());
    }

    public function test_the_api_answers_with_or_without_the_row(): void
    {
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        [, $secret] = ApiKey::issue('Demo', ['catalogue' => ['read']]);

        $this->withToken($secret)->getJson('/api/v1/brands')->assertOk();

        $this->addRow();
        $this->withToken($secret)->getJson('/api/v1/brands')->assertOk();

        $this->migrate();
        $this->withToken($secret)->getJson('/api/v1/brands')->assertOk();
    }
}
