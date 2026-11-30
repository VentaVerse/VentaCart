<?php

namespace Tests\Feature\Media;

use App\Models\Permission;
use App\Models\Role;
use Database\Factories\MediaFileFactory;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The migrations that bring the library's index to its full shape, drop the tables nothing
 * writes any more, and rename media.create to media.upload.
 */
class MediaMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(string $name): object
    {
        return require database_path("migrations/{$name}.php");
    }

    public function test_media_files_has_every_column_and_a_video_row_has_no_size_in_pixels(): void
    {
        foreach (['id', 'path', 'width', 'height', 'bytes', 'mime', 'duration_ms', 'created_by', 'created_by_name', 'created_at', 'updated_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('media_files', $column), $column);
        }

        DB::table('media_files')->insert(['path' => 'media/clip.mp4', 'width' => null, 'height' => null, 'mime' => 'video/mp4', 'duration_ms' => 12500]);
        $this->assertSame(12500, (int) DB::table('media_files')->value('duration_ms'));
    }

    public function test_running_the_column_migration_again_changes_nothing(): void
    {
        DB::table('media_files')->insert(['path' => 'media/a.jpg', 'width' => 4, 'height' => 3]);

        $this->migration('2026_12_01_100000_add_file_details_to_media_files')->up();

        $row = DB::table('media_files')->first();
        $this->assertSame([4, 3, null], [(int) $row->width, (int) $row->height, $row->bytes]);
    }

    public function test_the_column_migration_refuses_to_roll_back_while_rows_remain(): void
    {
        MediaFileFactory::new()->create();

        try {
            $this->migration('2026_12_01_100000_add_file_details_to_media_files')->down();
            $this->fail('The rollback ran with rows in the table.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('media_files still holds rows', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('media_files', 'bytes'));
    }

    public function test_path_is_unique_and_case_sensitive(): void
    {
        DB::table('media_files')->insert(['path' => 'media/A.jpg']);
        DB::table('media_files')->insert(['path' => 'media/a.jpg']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('media_files')->insert(['path' => 'media/a.jpg']);
    }

    public function test_the_collation_follows_the_server(): void
    {
        $migration = $this->migration('2026_12_01_100000_add_file_details_to_media_files');

        $this->assertSame('utf8mb4_0900_bin', $migration->pathCollation('mysql', '8.4.1-0ubuntu'));
        $this->assertSame('utf8mb4_nopad_bin', $migration->pathCollation('mysql', '10.11.6-MariaDB-1'));
        $this->assertSame('utf8mb4_nopad_bin', $migration->pathCollation('mariadb', '11.4.2'));
        $this->assertNull($migration->pathCollation('sqlite', '3.45.0'));
    }

    public function test_created_by_is_nulled_when_the_user_is_deleted(): void
    {
        $user = \App\Models\User::factory()->create(['name' => 'Maria Santos']);
        MediaFileFactory::new()->create(['created_by' => $user->id, 'created_by_name' => 'Maria Santos']);

        DB::table('users')->where('id', $user->id)->delete();

        $row = DB::table('media_files')->first();
        $this->assertNull($row->created_by);
        $this->assertSame('Maria Santos', $row->created_by_name);
    }

    public function test_the_old_media_tables_are_gone(): void
    {
        $this->assertFalse(Schema::hasTable('store_media'));
        $this->assertFalse(Schema::hasTable('media_folders'));
        $this->assertFalse(Schema::hasColumn('product_images', 'store_media_id'));
    }

    public function test_dropping_the_old_tables_refuses_while_they_hold_rows(): void
    {
        $migration = $this->migration('2026_12_01_100100_drop_store_media_tables');
        $migration->down();
        DB::table('stores')->insertOrIgnore(['id' => 1, 'name' => 'Demo Store', 'code' => 'demo']);
        DB::table('store_media')->insert([
            'store_id' => 1, 'path' => 'media/a.jpg', 'original_filename' => 'a.jpg', 'mime_type' => 'image/jpeg',
        ]);

        try {
            $migration->up();
            $this->fail('The tables were dropped while holding rows.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('store_media still holds rows', $e->getMessage());
        }
        $this->assertTrue(Schema::hasTable('store_media'));

        DB::table('store_media')->delete();
        $migration->up();
        $migration->up();
        $this->assertFalse(Schema::hasTable('store_media'));
    }

    public function test_media_create_grants_become_media_upload(): void
    {
        $migration = $this->migration('2026_12_01_100200_rename_media_create_permission_to_upload');
        $migration->down();
        $create = Permission::where('slug', 'media.create')->first()
            ?? Permission::create(['slug' => 'media.create', 'name' => 'Create Media', 'group' => 'media']);
        $view = Permission::firstOrCreate(['slug' => 'media.view'], ['name' => 'View Media', 'group' => 'media']);
        Role::create(['slug' => 'catalog-editor', 'name' => 'Catalog Editor'])->permissions()->sync([$view->id, $create->id]);
        Role::create(['slug' => 'viewer', 'name' => 'Viewer'])->permissions()->sync([$view->id]);

        $migration->up();
        $migration->up();

        $this->assertSame(0, Permission::where('slug', 'media.create')->count());
        $upload = Permission::where('slug', 'media.upload')->firstOrFail();
        $this->assertSame('Upload Media', $upload->name);
        $this->assertContains('media.upload', $this->slugsOf('catalog-editor'));
        $this->assertNotContains('media.upload', $this->slugsOf('viewer'));
    }

    public function test_grants_move_when_media_upload_already_exists(): void
    {
        $create = Permission::firstOrCreate(['slug' => 'media.create'], ['name' => 'Create Media', 'group' => 'media']);
        $upload = Permission::firstOrCreate(['slug' => 'media.upload'], ['name' => 'Upload Media', 'group' => 'media']);
        Role::create(['slug' => 'catalog-editor', 'name' => 'Catalog Editor'])->permissions()->sync([$create->id]);
        Role::create(['slug' => 'both', 'name' => 'Both'])->permissions()->sync([$create->id, $upload->id]);

        $this->migration('2026_12_01_100200_rename_media_create_permission_to_upload')->up();

        $this->assertSame(0, Permission::where('slug', 'media.create')->count());
        $this->assertSame(['media.upload'], $this->slugsOf('catalog-editor'));
        $this->assertSame(['media.upload'], $this->slugsOf('both'));
    }

    public function test_a_fresh_store_manager_can_upload_and_edit(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $this->assertContains('media.upload', $this->slugsOf('store-manager'));
        $this->assertContains('media.edit', $this->slugsOf('store-manager'));
        $this->assertNotContains('media.create', $this->slugsOf('store-manager'));
        $this->assertNotContains('media.upload', $this->slugsOf('staff'));
    }

    /** @return list<string> */
    private function slugsOf(string $role): array
    {
        return Role::where('slug', $role)->firstOrFail()->permissions()->pluck('slug')->all();
    }
}
