<?php

namespace Tests\Feature\AdminV2;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsHubTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The settings list's own page is not a redirect: it shows the list and
     * General's pane, whose form posts to General's own save route. On a
     * phone the same page shows the list alone, which the layout decides.
     */
    public function test_the_settings_page_shows_the_list_and_general(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('set-shell--landing', false)
            ->assertSeeInOrder(['Store', 'Selling', 'Access', 'System'])
            ->assertSee('Scheduled tasks')->assertSee('Email')
            ->assertSee('<h1 class="phead__title">General</h1>', false)
            ->assertSee('action="' . route('admin.settings.identity.update') . '"', false)
            ->assertSee('name="site_name"', false);
    }

    public function test_a_pane_page_links_back_to_the_list(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.section', 'mail'))
            ->assertOk()
            ->assertSee('set-shell--pane', false)
            ->assertSee('<a class="set-shell__back" href="' . route('admin.settings.index') . '">', false);
    }

    public function test_the_current_item_is_marked_in_the_list(): void
    {
        $this->actingAs(User::factory()->create());

        $html = $this->get(route('admin.settings.section', 'mail'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="' . preg_quote(route('admin.settings.section', 'mail'), '#') . '"\s+class="set-row is-active"\s+aria-current="page"#',
            $html
        );
    }

    public function test_the_list_holds_no_second_door_to_a_page_kept_elsewhere(): void
    {
        $this->actingAs(User::factory()->create());

        // Payments, shipping and couriers are reached where they live, never through a row here.
        $html = $this->get(route('admin.settings.index'))->assertOk()->getContent();
        $list = substr($html, strpos($html, 'class="set-shell__list"'));
        $list = substr($list, 0, strpos($list, '</nav>'));

        $this->assertStringNotContainsString('set-row--out', $list);
        $this->assertStringNotContainsString('Set elsewhere', $list);
        foreach (['admin.payment-settings.index', 'admin.shipping-settings.index', 'admin.shipping-couriers.index'] as $route) {
            $this->assertStringNotContainsString('href="'.route($route).'"', $list);
        }

        foreach (config('admin-settings-nav') as $group) {
            foreach ($group['items'] as $item) {
                $this->assertArrayNotHasKey('elsewhere', $item, $item['key'].' points out of Settings');
            }
        }
    }

    public function test_tab_param_redirects_to_section(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.index', ['tab' => 'mail']))
            ->assertRedirect(route('admin.settings.section', 'mail'));
        $this->get(route('admin.settings.index', ['tab' => 'currency']))
            ->assertRedirect(route('admin.settings.section', 'currencies'));
        $this->get(route('admin.settings.index', ['tab' => 'automations']))
            ->assertRedirect(route('admin.settings.section', 'scheduled-tasks'));
    }

    public function test_hub_requires_auth(): void
    {
        $this->get(route('admin.settings.index'))->assertRedirect();
    }
}
