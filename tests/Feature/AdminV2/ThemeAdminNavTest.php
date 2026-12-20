<?php

namespace Tests\Feature\AdminV2;

use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\UsesSampleTheme;
use Tests\TestCase;

/**
 * A theme may put an entry in a group of the admin menu (theme.json
 * "admin_nav"), the same way an extension does.
 */
class ThemeAdminNavTest extends TestCase
{
    use RefreshDatabase;
    use UsesSampleTheme;

    protected function setUp(): void
    {
        parent::setUp();
        app(ExtensionManager::class)->install('theme');
        app(ExtensionManager::class)->bootEnabled();
    }

    /** @param  array<string, mixed>  $extra */
    private function entry(array $extra = []): array
    {
        return ['admin_nav' => [array_merge([
            'group' => 'Storefront',
            'after' => 'themes',
            'key' => 'sample-two',
            'label' => 'Sample Two',
            'route' => 'admin.dashboard',
            'icon' => 'layers',
        ], $extra)]];
    }

    /** @return list<string> */
    private function storefrontKeys(): array
    {
        foreach (AdminNav::groups(User::factory()->create()) as $group) {
            if (($group['label'] ?? null) === 'Storefront') {
                return array_column($group['items'], 'key');
            }
        }

        return [];
    }

    public function test_an_installed_theme_that_is_not_live_adds_its_entry(): void
    {
        $this->installSampleTheme(manifest: $this->entry());

        $this->assertNotSame($this->sampleTheme, app(ThemeService::class)->getActiveTheme());
        $this->assertSame(['home-page', 'themes', 'sample-two'], $this->storefrontKeys());
    }

    public function test_an_uninstalled_theme_adds_nothing(): void
    {
        $this->makeSampleTheme($this->entry());
        $this->assertNotContains('sample-two', $this->storefrontKeys());

        $this->installSampleTheme(manifest: $this->entry());
        app(ExtensionManager::class)->uninstall(ThemeService::registryName($this->sampleTheme));
        app()->forgetInstance(ExtensionManager::class);

        $this->assertNotContains('sample-two', $this->storefrontKeys());
    }

    public function test_an_entry_whose_route_does_not_exist_is_dropped(): void
    {
        $this->installSampleTheme(manifest: $this->entry(['route' => 'admin.no-such-page']));

        $this->assertNotContains('sample-two', $this->storefrontKeys());
    }

    public function test_core_wins_a_key_collision(): void
    {
        $this->installSampleTheme(manifest: $this->entry(['key' => 'themes', 'label' => 'Not Themes']));

        $storefront = collect(AdminNav::groups(User::factory()->create()))->firstWhere('label', 'Storefront');
        $this->assertSame(['Home page', 'Themes'], array_column($storefront['items'], 'label'));
    }

    /** The theme's own editor pages light its entry, not Themes. */
    public function test_the_theme_editor_pages_light_its_entry(): void
    {
        $prefix = trim((string) config('admin.prefix', 'admin'), '/');
        Route::get($prefix.'/extensions/theme/sample-two/editor/{page?}', fn () => 'ok')->name('admin.sample-two.editor');
        app('router')->getRoutes()->refreshNameLookups();

        $this->installSampleTheme(manifest: $this->entry(['route' => 'admin.sample-two.editor']));
        $path = '/'.$prefix.'/extensions/theme/sample-two/editor/colors';

        $this->assertSame(['group' => 'Storefront', 'item' => 'sample-two'], AdminNav::activeItemKey($path));
        $this->assertSame(['group' => 'Storefront', 'item' => 'themes'], AdminNav::activeItemKey('/'.$prefix.'/extensions/theme'));
    }
}
