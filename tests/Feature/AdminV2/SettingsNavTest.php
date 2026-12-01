<?php

namespace Tests\Feature\AdminV2;

use App\Support\SettingsNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_groups_are_the_settings_hub_groups(): void
    {
        // Payments, shipping and fulfillment settings live in the Extensions area.
        $labels = collect(SettingsNav::groups(null))->pluck('label')->all();
        $this->assertSame(['Store', 'Selling', 'Access', 'System', 'Set elsewhere'], $labels);
    }

    /** One list drives the settings list, its search, the palette and the section pages. */
    public function test_there_is_one_settings_registry(): void
    {
        $this->assertFileDoesNotExist(config_path('settings-nav.php'));
        $this->assertNull(config('settings-nav'));
    }

    /** Every section page has a card, and every card wears its page's title. */
    public function test_every_section_page_has_an_item_named_as_its_title(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());

        foreach (['general', 'branding', 'catalog', 'checkout', 'mail', 'security', 'scheduled-tasks', 'logs'] as $section) {
            $item = SettingsNav::find($section);
            $this->assertNotNull($item, "No settings item for {$section}");
            $html = $this->get(SettingsNav::url($item))->assertOk()->getContent();
            $this->assertStringContainsString('<h1 class="phead__title">' . $item['label'] . '</h1>', html_entity_decode($html));
        }

        // Currencies is still drawn with the earlier styles, under its own heading.
        $item = SettingsNav::find('currencies');
        $html = $this->get(SettingsNav::url($item))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="v-head__title">' . $item['label'] . '</h1>', html_entity_decode($html));

        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSee('href="' . route('admin.settings.section', 'catalog') . '"', false)
            ->assertSee('How products list on the storefront.');
    }

    public function test_every_item_resolves_to_a_real_route(): void
    {
        foreach (SettingsNav::groups(null) as $group) {
            foreach ($group['items'] as $item) {
                $this->assertTrue(
                    app('router')->has($item['route']),
                    "Route {$item['route']} for settings card '{$item['label']}' is not defined"
                );
            }
        }
    }

    public function test_find_returns_item_with_group(): void
    {
        $item = SettingsNav::find('mail');
        $this->assertNotNull($item);
        // The label is Email; the key, route and settings group stay mail.
        $this->assertSame('Store', $item['group']);
        $this->assertSame('Email', $item['label']);
        $this->assertSame('mail', $item['section']);
        $this->assertNull(SettingsNav::find('nonexistent'));
    }

    public function test_palette_entries_are_prefixed_and_flat(): void
    {
        $entries = SettingsNav::paletteEntries(null);
        // Rows kept elsewhere are found under their own area, not as settings.
        $this->assertNotContains('Settings: Payments', array_column($entries, 'label'));
        $this->assertNotEmpty($entries);
        foreach ($entries as $e) {
            $this->assertStringStartsWith('Settings: ', $e['label']);
            $this->assertSame('Settings', $e['group']);
            $this->assertStringStartsWith('http', $e['url']);
        }
    }
}
