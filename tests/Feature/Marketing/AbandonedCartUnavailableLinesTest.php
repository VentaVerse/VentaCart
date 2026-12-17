<?php

namespace Tests\Feature\Marketing;

use App\Mail\TemplateMail;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\AbandonedCarts\Models\AbandonedCartRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A cart keeps lines whose product is gone. Abandoned cart reminders, the
 * carts pages and the dashboard must not fail on them, and must never
 * advertise a line that cannot be bought.
 */
class AbandonedCartUnavailableLinesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('abandoned-carts');
        $manager->bootEnabled();
        Mail::fake();

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.test', 'password' => 'secret', 'enabled' => true,
        ]);

        Setting::create(['group' => 'abandoned_cart', 'key' => 'enabled', 'value' => '1']);
        $template = EmailTemplate::create([
            'store_id' => 1, 'slug' => 'abandoned_cart_reminder', 'name' => 'Reminder', 'subject' => 'Still thinking it over?',
            'body' => '<div>{cart_items}</div><p>Total {cart_total}</p>', 'type' => 'customer', 'is_active' => true,
        ]);
        AbandonedCartRule::create([
            'store_id' => 1, 'email_template_id' => $template->id, 'max_sends' => 3,
            'min_cart_age_hours' => 1, 'priority' => 1, 'is_active' => true,
        ]);
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::create($extra + [
            'store_id' => 1, 'name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name)),
            'price' => 100, 'quantity' => 10, 'is_active' => true, 'track_stock' => true,
        ]);
    }

    /** @param  list<Product>  $products */
    private function cartWith(array $products): Cart
    {
        $cart = Cart::create(['store_id' => 1, 'customer_id' => $this->customer->id]);
        foreach ($products as $product) {
            $cart->items()->create(['product_id' => $product->id, 'name' => $product->name, 'price' => $product->price, 'quantity' => 2]);
        }
        Cart::whereKey($cart->id)->update(['updated_at' => now()->subDays(2)]);

        return $cart->fresh();
    }

    /** The command is registered by the extension after the app booted, so it is run directly. */
    private function notify(): void
    {
        $command = app(\Extensions\AbandonedCarts\Console\SendAbandonedCartNotifications::class);
        $command->setLaravel(app());
        $this->assertSame(0, $command->run(new \Symfony\Component\Console\Input\ArrayInput([]), new \Symfony\Component\Console\Output\BufferedOutput()));
    }

    public function test_a_reminder_lists_only_lines_that_can_be_bought(): void
    {
        $kept = $this->product('Demo Pedal');
        $gone = $this->product('Demo Cable');
        $out = $this->product('Demo Strap', ['quantity' => 0]);
        $this->cartWith([$kept, $gone, $out]);
        $gone->delete();

        $this->notify();

        Mail::assertSent(TemplateMail::class, function (TemplateMail $mail) {
            $body = $mail->renderedBody;

            return str_contains($body, 'Demo Pedal')
                && ! str_contains($body, 'Demo Cable')
                && ! str_contains($body, 'Demo Strap')
                && str_contains($body, 'Total 200.00');
        });
    }

    public function test_a_cart_with_nothing_to_buy_gets_no_reminder(): void
    {
        $gone = $this->product('Demo Cable');
        $off = $this->product('Demo Strap');
        $this->cartWith([$gone, $off]);
        $gone->delete();
        $off->update(['is_active' => false]);

        $this->notify();

        Mail::assertNothingSent();
    }

    public function test_the_admin_pages_and_the_dashboard_take_a_line_without_a_product(): void
    {
        $gone = $this->product('Demo Cable');
        $cart = $this->cartWith([$gone]);
        $gone->delete();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.abandoned-carts.index'))->assertOk();
        $this->get(route('admin.abandoned-carts.show', $cart))->assertOk()->assertSee('Demo Cable');
        $this->get(route('admin.abandoned-carts.recovered'))->assertOk();

        $this->assertSame(0, Cart::withBuyableLines()->count(), 'Nothing in it can be bought, so it is not recoverable.');

        $this->cartWith([$this->product('Demo Pedal')]);
        $this->assertSame(1, Cart::withBuyableLines()->count());
    }
}
