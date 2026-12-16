<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Services\ThemeService;
use App\Support\StoreIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The store's accent color: set on the Branding page, read by themes, and
 * always a plain hex code, since it is printed into a style attribute.
 */
class StoreAccentColorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function fresh(): string
    {
        app(ThemeService::class)->clearCache();
        StoreIdentity::flush();

        return StoreIdentity::accentColor();
    }

    public function test_a_store_without_one_gets_the_default(): void
    {
        $this->assertSame('#2f55e4', $this->fresh());
    }

    public function test_the_branding_page_saves_it_in_lowercase(): void
    {
        $this->post(route('admin.settings.identity.update'), ['accent_color' => '#AA3300'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('#aa3300', Setting::where('group', 'identity')->where('key', 'accent_color')->value('value'));
        $this->assertSame('#aa3300', $this->fresh());
        $this->get(route('admin.settings.section', 'branding'))->assertOk()->assertSee('value="#aa3300"', false);
    }

    public function test_anything_but_a_hex_code_is_refused(): void
    {
        foreach (['red', '#abc', '#12345g', '#123456;background:url(x)'] as $bad) {
            $this->post(route('admin.settings.identity.update'), ['accent_color' => $bad])
                ->assertSessionHasErrors('accent_color');
        }

        $this->assertSame('#2f55e4', $this->fresh());
    }

    public function test_blank_goes_back_to_the_default(): void
    {
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'accent_color'], ['value' => '#112233']);

        $this->post(route('admin.settings.identity.update'), ['accent_color' => ''])->assertSessionHasNoErrors();

        $this->assertSame('#2f55e4', $this->fresh());
    }

    public function test_a_bad_stored_value_never_reaches_the_page(): void
    {
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'accent_color'], ['value' => '"><script>']);

        $this->assertSame('#2f55e4', $this->fresh());
    }
}
