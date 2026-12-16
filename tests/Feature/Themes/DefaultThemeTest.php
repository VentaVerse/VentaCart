<?php

namespace Tests\Feature\Themes;

use App\Models\Currency;
use App\Models\Setting;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The theme VentaCart ships with: its currency choice, and the home page of a new store. */
class DefaultThemeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $installsSampleTheme = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_dir(resource_path('themes/default'))) {
            $this->markTestSkipped('The default theme is not here.');
        }
        config(['themes.bundled' => 'default']);
        app(ExtensionManager::class)->install(ThemeService::registryName('default'));
        app()->forgetInstance(ExtensionManager::class);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'active_theme'], ['value' => 'default']);
        $this->withoutVite();

        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'is_default' => true, 'is_enabled' => true]);
        Currency::create(['code' => 'EUR', 'name' => 'Euro', 'symbol' => 'EUR ', 'rate' => 0.5, 'is_default' => false, 'is_enabled' => true]);
        app(ThemeService::class)->clearCache();
    }

    public function test_the_choice_is_in_the_header_and_in_the_menu_of_small_screens(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-currency>'));
        $this->assertStringContainsString('EUR Euro', $html, 'the menu has the names');
    }

    public function test_the_currency_picked_shows_as_picked(): void
    {
        $html = $this->withUnencryptedCookie(\App\Services\ThemeService::CURRENCY_COOKIE, 'EUR')->get('/')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'value="EUR" selected'));
    }

    public function test_one_currency_needs_no_choice(): void
    {
        Currency::where('code', 'EUR')->update(['is_enabled' => false]);
        app(ThemeService::class)->clearCache();

        $this->assertStringNotContainsString('data-currency>', $this->get('/')->assertOk()->getContent());
    }

    public function test_a_new_store_without_home_page_sections_shows_a_welcome(): void
    {
        $this->get('/')->assertOk()->assertSee('Welcome to ' . \App\Support\StoreIdentity::name());
    }
}
