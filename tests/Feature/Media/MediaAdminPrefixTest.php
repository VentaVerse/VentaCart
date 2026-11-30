<?php

namespace Tests\Feature\Media;

use App\Providers\MediaServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/**
 * A store that moves its admin to a prefix of its own keeps the library there too, so its old
 * address gives nothing away, and the library's pages refuse to be framed by another site.
 */
class MediaAdminPrefixTest extends TestCase
{
    use RefreshDatabase;

    /** The library's routes as a boot with this admin prefix mounts them; every other route stays. */
    private function mountWithPrefix(string $prefix): void
    {
        config(['admin.prefix' => $prefix]);
        (new MediaServiceProvider($this->app))->followAdminPrefix();
        $this->remountLibrary();
    }

    private function remountLibrary(): void
    {
        $others = new RouteCollection;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'media.')) {
                $others->add($route);
            }
        }
        Route::setRoutes($others);
        require app_path('Support/Media/Http/routes.php');
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_the_library_follows_a_custom_admin_prefix(): void
    {
        $this->withoutVite();
        $this->mountWithPrefix('xyz');
        $this->actingAs(MediaUser::make());

        $this->assertSame(url('/xyz/media'), route('media.index'));
        $this->get('/xyz/media')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'");
        $this->getJson('/xyz/media/tree')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/admin/media')->assertNotFound();
    }

    public function test_a_route_with_the_admin_session_middleware_refuses_framing_wherever_it_sits(): void
    {
        $this->withoutVite();
        // The admin prefix moved, but the library still sits under its old one.
        config(['media.routes.prefix' => 'admin', 'admin.prefix' => 'xyz']);
        $this->remountLibrary();
        $this->actingAs(MediaUser::make());

        $this->get('/admin/media')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }
}
