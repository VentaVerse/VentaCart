<?php

namespace Tests\Feature\Marketing;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\EmailTemplate;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\AbandonedCarts\Models\AbandonedCartRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Abandoned carts' pages, drawn with the admin UI kit in their own settings shell: the carts list
 * with its figures, filters, rows and the delete-all actions in the overflow menu; one cart under
 * a link back; the rules and templates lists and records; and the settings. The writes are the
 * same as before, except that a rule may only use a reminder template.
 */
class AbandonedCartAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('abandoned-carts');
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    private function cart(?Customer $customer = null): Cart
    {
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal-'.uniqid(), 'sku' => 'DEMO-001', 'price' => 1000]);
        $cart = Cart::create(['store_id' => 1, 'customer_id' => $customer?->id, 'session_id' => $customer ? null : 'guest-session-demo']);
        CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 2, 'name' => 'Demo Pedal', 'price' => 1000]);
        Cart::whereKey($cart->id)->update(['updated_at' => now()->subDays(2)]);

        return $cart->fresh();
    }

    private function template(string $slug = 'abandoned_cart_reminder'): EmailTemplate
    {
        return EmailTemplate::create(['store_id' => 1, 'slug' => $slug, 'name' => 'Reminder', 'subject' => 'Still thinking it over?', 'body' => '<p>Hi {customer_name}</p>', 'type' => 'customer', 'is_active' => true]);
    }

    public function test_the_carts_list_has_figures_filters_rows_and_the_delete_all_menu(): void
    {
        $customer = Customer::create(['store_id' => 1, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'password' => 'secret', 'enabled' => true]);
        $registered = $this->cart($customer);
        $this->cart();

        $html = $this->get(route('admin.abandoned-carts.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<nav aria-label="Abandoned carts">', $html);
        $this->assertStringContainsString('<h1 class="phead__title">Carts</h1>', $html);
        $this->assertSame(2, substr_count($html, 'class="stat__label"'));
        $this->assertStringContainsString('data-list-filter="type"', $html);
        $this->assertSame(2, preg_match_all('/<tr data-cart="/', $html), $html);
        $this->assertStringContainsString('Maria Santos', $html);
        $this->assertStringContainsString('action="'.route('admin.abandoned-carts.destroy', $registered).'"', $html);
        $this->assertMatchesRegularExpression('/id="carts-more".*?name="type" value="guest".*?name="type" value="all"/s', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $html = $this->get(route('admin.abandoned-carts.index', ['type' => 'guest']))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/<tr data-cart="/', $html));
        $this->assertStringContainsString('Clear filters', $html);
    }

    public function test_one_cart_opens_under_a_link_back(): void
    {
        $cart = $this->cart();

        $html = $this->get(route('admin.abandoned-carts.show', $cart))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Cart '.$cart->id.'</h1>', $html);
        $this->assertStringContainsString('class="phead__back" href="'.route('admin.abandoned-carts.index').'"', $html);
        $this->assertStringContainsString('Demo Pedal', $html);
        $this->assertStringContainsString('A guest', $html);
        $this->assertMatchesRegularExpression('/id="cart-more".*?action="'.preg_quote(route('admin.abandoned-carts.destroy', $cart), '/').'"/s', $html);
    }

    public function test_the_rule_record_saves_and_refuses_a_template_from_outside(): void
    {
        $template = $this->template();
        $foreign = EmailTemplate::create(['store_id' => 1, 'slug' => 'order_confirmation', 'name' => 'Order confirmation', 'subject' => 'Thanks', 'body' => 'x', 'type' => 'customer', 'is_active' => true]);

        $html = $this->get(route('admin.abandoned-carts.rules.create'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">New rule</h1>', $html);
        $this->assertStringContainsString('id="rule-form"', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('Order confirmation', $html);

        $this->from(route('admin.abandoned-carts.rules.create'))->post(route('admin.abandoned-carts.rules.store'), [
            'email_template_id' => $foreign->id, 'max_sends' => 1, 'min_cart_age_hours' => 2, 'priority' => 1, 'is_active' => '1',
        ])->assertRedirect(route('admin.abandoned-carts.rules.create'))->assertSessionHasErrors('email_template_id');

        $this->post(route('admin.abandoned-carts.rules.store'), [
            'email_template_id' => $template->id, 'max_sends' => 2, 'min_cart_age_hours' => 3, 'priority' => 5, 'is_active' => '1',
        ])->assertRedirect(route('admin.abandoned-carts.rules'));
        $rule = AbandonedCartRule::firstOrFail();
        $this->assertSame(3, (int) $rule->min_cart_age_hours);

        $html = $this->get(route('admin.abandoned-carts.rules'))->assertOk()->getContent();
        $this->assertStringContainsString('data-rule="'.$rule->id.'"', $html);
        $this->assertStringContainsString('href="'.route('admin.abandoned-carts.rules.edit', $rule).'"', $html);

        // A rule whose template was switched off still names it.
        $template->update(['is_active' => false]);
        $html = $this->get(route('admin.abandoned-carts.rules.edit', $rule))->assertOk()->getContent();
        $this->assertStringContainsString('Reminder (switched off)', $html);
        $this->assertMatchesRegularExpression('/id="rule-more".*?action="'.preg_quote(route('admin.abandoned-carts.rules.destroy', $rule), '/').'"/s', $html);
    }

    public function test_the_templates_list_and_record(): void
    {
        $template = $this->template();

        $html = $this->get(route('admin.abandoned-carts.templates'))->assertOk()->getContent();
        $this->assertStringContainsString('data-template="'.$template->id.'"', $html);
        $this->assertStringContainsString('action="'.route('admin.abandoned-carts.templates.toggle', $template).'"', $html);
        $this->assertStringContainsString('data-send-test', $html);
        $this->assertStringNotContainsString('@js', $html);
        $this->assertStringContainsString('href="'.route('admin.abandoned-carts.templates.create').'"', $html);

        $html = $this->get(route('admin.abandoned-carts.templates.edit', $template))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Reminder</h1>', $html);
        $this->assertStringContainsString('id="template-body"', $html);
        $this->assertStringContainsString('{customer_name}', $html);
        $this->assertStringNotContainsString('name="slug"', $html);

        $html = $this->get(route('admin.abandoned-carts.templates.create'))->assertOk()->getContent();
        $this->assertStringContainsString('name="slug"', $html);
        $this->assertStringContainsString('value="abandoned_cart_"', $html);
    }

    public function test_the_settings_save(): void
    {
        $html = $this->get(route('admin.abandoned-carts.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Settings</h1>', $html);
        $this->assertStringContainsString('name="enabled"', $html);
        $this->assertStringContainsString('name="skip_out_of_stock"', $html);

        $this->post(route('admin.abandoned-carts.settings.update'), ['enabled' => '1', 'skip_out_of_stock' => '0'])
            ->assertRedirect(route('admin.abandoned-carts.settings'));
        $this->assertDatabaseHas('settings', ['group' => 'abandoned_cart', 'key' => 'enabled', 'value' => '1']);
    }
}
