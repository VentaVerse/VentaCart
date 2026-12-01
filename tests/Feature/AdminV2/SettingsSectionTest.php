<?php

namespace Tests\Feature\AdminV2;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_section_404s(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('admin.settings.section', 'bogus'))->assertNotFound();
    }

    public function test_external_key_is_not_a_section(): void
    {
        $this->actingAs(User::factory()->create());

        // Payments left Settings for the Extensions area, so the literal
        // route registered before the {section} catch-all is a 301 to its
        // new home, proving the literal wins over the wildcard.
        $this->get(route('admin.settings.section', 'payments'))
            ->assertStatus(301)
            ->assertRedirect(route('admin.payment-settings.index'));
    }

    public function test_mail_section_renders_in_the_settings_shell(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.section', 'mail'))
            ->assertOk()
            ->assertSee('data-settings-shell', false)
            ->assertSee('<h1 class="phead__title">Email</h1>', false)
            ->assertSee('Mail server');
    }

    /**
     * Two purpose-named checkout messages, each with its own switch and
     * label, set on the Checkout and stock page. Core owns the fields;
     * fulfillment reads the courier message.
     */
    public function test_checkout_section_offers_the_two_order_message_settings(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.section', 'checkout'))
            ->assertOk()
            ->assertSee('Order messages')
            ->assertSee('Message to Store')
            ->assertSee('Message to Courier')
            ->assertSee('name="groups[checkout][comment_store_enabled]"', false)
            ->assertSee('name="groups[checkout][comment_store_label]"', false)
            ->assertSee('name="groups[checkout][comment_courier_enabled]"', false)
            ->assertSee('name="groups[checkout][comment_courier_label]"', false);
    }

    public function test_every_section_renders(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['general', 'branding', 'mail', 'catalog', 'checkout', 'currencies', 'security', 'scheduled-tasks', 'logs'] as $section) {
            $this->get(route('admin.settings.section', $section))->assertOk();
        }
    }

    public function test_mail_form_saves_through_shared_endpoint(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post(route('admin.settings.update'), [
            'group' => 'mail',
            '_redirect' => route('admin.settings.section', 'mail'),
            'settings' => ['host' => 'smtp.example.test', 'port' => '587'],
        ])->assertRedirect(route('admin.settings.section', 'mail'));

        $this->assertDatabaseHas('settings', ['group' => 'mail', 'key' => 'host', 'value' => 'smtp.example.test']);
    }

    public function test_old_tabbed_view_is_gone(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/admin/settings/index.blade.php'));
    }

    /**
     * The API section moved to the extension's own page, and the single
     * shared token it used to mint was replaced by named keys with
     * permissions. What is asserted here is only that the old address still
     * leads somewhere: the keys themselves are covered by
     * ApiKeyPermissionTest and ErpApiKeyScreenTest.
     */
    public function test_the_api_section_redirects_to_the_extension_page(): void
    {
        app(\App\Services\ExtensionManager::class)->install('erp-sync');
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.section', 'api'))->assertStatus(301);
    }

    public function test_mail_section_driver_options_match_supported_set(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('admin.settings.section', 'mail'));

        $response->assertOk();
        $response->assertSee('<option value="smtp"', false);
        $response->assertSee('<option value="mail"', false);
        $response->assertDontSee('<option value="sendmail"', false);
        $response->assertDontSee('<option value="log"', false);
    }
}
