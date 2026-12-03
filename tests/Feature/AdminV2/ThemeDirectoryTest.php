<?php

namespace Tests\Feature\AdminV2;

use App\Models\Setting;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The theme extension's home is a DIRECTORY, not the editor.
 *
 * It used to open straight into colour controls, which made the platform look
 * like it had one possible appearance. A theme system's home should answer
 * "what is installed and what is running" first, and the editor should be
 * something you reach by choosing a theme.
 */
class ThemeDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(ExtensionManager::class)->install('theme');
        app(ExtensionManager::class)->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    public function test_the_extension_home_lists_the_installed_themes(): void
    {
        $this->get(route('admin.theme.index'))
            ->assertOk()
            ->assertSee('Themes', false)
            ->assertSee('Sample', false)
            ->assertSee('Version', false);
    }

    /** Where a theme sits on disk is a developer's detail, not the store owner's. */
    public function test_the_directory_does_not_show_where_a_theme_is_stored(): void
    {
        $this->get(route('admin.theme.index'))->assertOk()
            ->assertDontSee('resources/themes/', false)
            ->assertDontSee('<dt>Folder</dt>', false);
    }

    /** Which theme is running is stated, not implied by button order. */
    public function test_the_running_theme_is_marked_live(): void
    {
        $this->get(route('admin.theme.index'))->assertOk()->assertSee('Live', false);
    }

    public function test_activating_an_installed_theme_points_the_storefront_at_it(): void
    {
        $this->post(route('admin.theme.activate'), ['theme' => ThemeService::bundled()])->assertRedirect();

        app(ThemeService::class)->clearCache();
        $this->assertSame(ThemeService::bundled(), Setting::where('group', 'identity')->where('key', 'active_theme')->value('value'));
    }

    /** A slug nobody installed must not become the active theme. */
    public function test_activating_a_theme_that_does_not_exist_is_refused(): void
    {
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'active_theme'], ['value' => ThemeService::bundled()]);

        $this->post(route('admin.theme.activate'), ['theme' => 'not-a-theme'])
            ->assertRedirect()
            ->assertSessionHas('error');

        app(ThemeService::class)->clearCache();
        $this->assertSame(ThemeService::bundled(), app(ThemeService::class)->getActiveTheme());
    }

    /** The list is drawn with the admin UI kit: the live row's Edit or menu, and Uninstall behind the kit's confirm. */
    public function test_the_list_is_a_kit_list_with_uninstall_behind_a_confirm(): void
    {
        $slug = ThemeService::bundled();
        $html = $this->get(route('admin.theme.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Themes</h1>', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertMatchesRegularExpression('/<tr data-theme="'.preg_quote($slug, '/').'"[^>]*class="is-live"/', $html);
        $this->assertMatchesRegularExpression('/id="theme-menu-'.preg_quote($slug, '/').'".*?action="'.preg_quote(route('admin.theme.package.uninstall'), '/').'".*?data-confirm="Uninstall /s', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('confirm(', $html);
    }

    public function test_the_upload_page_is_a_kit_page(): void
    {
        $admin = User::factory()->create(['role_id' => \App\Models\Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin'])->id]);
        $this->actingAs($admin);

        $html = $this->get(route('admin.extensions.upload'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Upload a theme or extension</h1>', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.upload.store').'"', $html);
        $this->assertStringContainsString('enctype="multipart/form-data"', $html);
        $this->assertStringContainsString('No uploads yet', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $this->assertStringContainsString('href="'.route('admin.extensions.upload').'"', $this->get(route('admin.theme.index'))->getContent());
    }
}
