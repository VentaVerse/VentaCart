<?php

namespace Tests\Feature\Media;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Media\MediaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * <x-media-library /> is how a page offers the library: it prints the
 * script tags and the settings the library reads (addresses, limits and what
 * the signed-in person may do). Many fields on one page each include it, so
 * it prints once. A guest gets nothing, since every request would be refused.
 */
class MediaLibraryComponentTest extends TestCase
{
    use RefreshDatabase;

    /** @param  list<string>  $slugs */
    private function adminWith(array $slugs): User
    {
        $role = Role::firstOrCreate(['slug' => 'media-viewer'], ['name' => 'Media Viewer']);
        $role->permissions()->sync(collect($slugs)->map(fn (string $slug) => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'group' => 'media'],
        )->id));

        return User::factory()->create(['role_id' => $role->id]);
    }

    /** @return array<string, mixed> */
    private function configIn(string $html): array
    {
        $this->assertSame(1, preg_match(
            '#<script type="application/json" id="media-library-config">(.*?)</script>#s',
            $html,
            $match,
        ));

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_component_prints_its_config_once_with_the_users_permissions(): void
    {
        $this->withoutVite();
        $this->startSession();
        $this->actingAs($this->adminWith(['media.view']));

        $html = (string) $this->blade('<x-media-library /><div>Demo Store</div><x-media-library />');

        $this->assertSame(1, substr_count($html, 'id="media-library-config"'));

        $config = $this->configIn($html);

        // Only the endpoints a viewer may call are listed, so the script offers no other tool.
        $this->assertSame(['browse', 'tree', 'usage'], array_keys($config['urls']));
        $this->assertSame(route('media.browse'), $config['urls']['browse']);
        $this->assertIsString($config['token']);
        $this->assertNotSame('', $config['token']);
        $this->assertSame('media', $config['root']);
        $this->assertSame(['view' => true, 'upload' => false, 'edit' => false, 'delete' => false], $config['can']);
        $this->assertSame(MediaRules::MAX_BYTES, $config['limits']['maxBytes']);
        $this->assertSame(MediaRules::MAX_FILES, $config['limits']['maxFiles']);
        $this->assertSame(MediaRules::PER_PAGE, $config['limits']['perPage']);
        $this->assertSame(['jpg', 'jpeg', 'png', 'gif', 'webp'], $config['limits']['accept']);
        $this->assertSame(['jpg', 'jpeg', 'png', 'webp'], $config['limits']['uploadAccept']);
        $this->assertSame(['mp4', 'mov', 'webm'], $config['limits']['videoAccept']);
    }

    public function test_the_component_gives_every_permission_to_a_super_admin(): void
    {
        $this->withoutVite();
        $role = Role::firstOrCreate(['slug' => Role::SUPER_ADMIN], ['name' => 'Super Admin']);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $config = $this->configIn((string) $this->blade('<x-media-library />'));

        $this->assertSame(['view' => true, 'upload' => true, 'edit' => true, 'delete' => true], $config['can']);
        $this->assertSame(['browse', 'tree', 'usage', 'upload', 'import', 'folder', 'rename', 'move', 'delete'], array_keys($config['urls']));
        $this->assertSame(route('media.import'), $config['urls']['import']);
        $this->assertSame(route('media.delete'), $config['urls']['delete']);
    }

    public function test_only_a_page_that_says_so_is_standalone(): void
    {
        $this->withoutVite();
        $this->actingAs($this->adminWith(['media.view']));

        $this->assertFalse($this->configIn((string) $this->blade('<x-media-library />'))['standalone']);
        $this->assertTrue($this->configIn((string) $this->blade('<x-media-library standalone />'))['standalone']);
    }

    public function test_the_component_prints_nothing_for_a_guest(): void
    {
        $this->withoutVite();

        $html = (string) $this->blade('<x-media-library />');

        $this->assertSame('', trim($html));
    }
}
