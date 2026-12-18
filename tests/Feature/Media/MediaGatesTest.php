<?php

namespace Tests\Feature\Media;

use App\Support\AdminPermissions;
use App\Support\Media\Http\MediaLibraryConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/** The library authorizes only through these Gate abilities, each granted by the admin permission of the same slug. */
class MediaGatesTest extends TestCase
{
    use BuildsMediaAccess;
    use RefreshDatabase;

    private const KEYS = ['media.view', 'media.upload', 'media.edit', 'media.delete'];

    public function test_media_abilities_follow_the_admin_permissions(): void
    {
        $nobody = $this->userWithKeys([], 'Pedro Reyes');
        $reader = $this->userWithKeys(['media.view']);
        $staff = $this->userWithKeys(['media.view', 'media.edit']);
        $super = MediaUser::make();

        foreach (self::KEYS as $key) {
            $this->assertTrue(Gate::has($key), $key.' is defined');
            $this->assertFalse(Gate::forUser($nobody)->allows($key), $key.' without a permission');
            $this->assertFalse(Gate::forUser(null)->allows($key), $key.' for a guest');
            $this->assertTrue(Gate::forUser($super)->allows($key), $key.' for a super admin');
        }

        // Read opens the library; Read/Write adds, arranges and deletes files.
        $this->assertTrue(Gate::forUser($reader)->allows('media.view'));
        foreach (['media.upload', 'media.edit', 'media.delete'] as $key) {
            $this->assertFalse(Gate::forUser($reader)->allows($key), $key);
            $this->assertTrue(Gate::forUser($staff)->allows($key), $key);
        }
    }

    public function test_the_old_create_permission_grants_nothing(): void
    {
        $old = $this->userWithKeys(['media.view', 'media.create']);

        $this->assertFalse(Gate::forUser($old)->allows('media.upload'));
        $this->assertFalse(Gate::forUser($old)->allows('media.edit'));
    }

    public function test_the_admin_permission_map_asks_each_route_for_its_ability(): void
    {
        $permissions = $this->app->make(AdminPermissions::class);

        foreach (MediaLibraryConfig::ENDPOINTS as $endpoint => [$name, $ability]) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertSame(\App\Providers\MediaServiceProvider::ABILITIES[$ability], $permissions->requirementFor($name, $route->methods()[0]), $endpoint);
        }
        $this->assertSame('media.view', $permissions->requirementFor('media.index', 'GET'));
        $this->assertContains('admin.session.cap', Route::getRoutes()->getByName('media.import')->gatherMiddleware());
    }
}
