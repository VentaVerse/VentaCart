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
            ->assertSeeInOrder(['Store', 'Selling', 'Access', 'System', 'Set elsewhere'])
            ->assertSee('Scheduled tasks')->assertSee('Email')->assertSee('Payments')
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

    public function test_a_row_kept_elsewhere_links_out_with_its_note(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('href="' . route('admin.payment-settings.index') . '"', false)
            ->assertSee('set-row set-row--out', false)
            ->assertSee('In Extensions');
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
