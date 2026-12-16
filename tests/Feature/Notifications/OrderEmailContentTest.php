<?php

namespace Tests\Feature\Notifications;

use App\Mail\TemplateMail;
use App\Models\EmailTemplate;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\OrderStatus;
use App\Services\CheckoutService;
use App\Support\StoreIdentity;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The order emails list every amount on the order, and what else a shopper looks for in one. */
class OrderEmailContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmailTemplateSeeder::class);
        Mail::fake();
    }

    private function order(): Order
    {
        $status = OrderStatus::firstOrCreate(['store_id' => 1, 'name' => 'Pending'], ['is_default' => true, 'sort_order' => 1]);
        $order = Order::create([
            'store_id' => 1, 'order_status_id' => $status->id,
            'first_name' => 'Juan', 'last_name' => "D'Cruz <b>", 'email' => 'juan@example.com', 'phone' => '9170000000',
            'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz', 'shipping_address_1' => '1 Mango St', 'shipping_city' => 'Makati City', 'shipping_postcode' => '1200',
            'billing_first_name' => 'Maria', 'billing_last_name' => 'Santos', 'billing_address_1' => '2 Narra St', 'billing_city' => 'Cebu City',
            'payment_method' => 'cod', 'comment' => 'Call {order_total} first',
            'subtotal' => 1000, 'shipping_cost' => 150, 'coupon_code' => 'WELCOME', 'coupon_discount' => 100,
            'total_lines' => [['code' => 'coupon', 'label' => 'Coupon', 'amount' => -100], ['code' => 'store_credit', 'label' => 'Store credit', 'amount' => -50]],
            'total' => 1000,
        ]);
        OrderProduct::create(['order_id' => $order->id, 'name' => 'Canvas Bag', 'variant_label' => 'Blue', 'quantity' => 2, 'price' => 500, 'total' => 1000]);

        return $order;
    }

    private function sent(string $to): TemplateMail
    {
        $mail = Mail::sent(TemplateMail::class, fn (TemplateMail $m) => $m->hasTo($to))->last();
        $this->assertNotNull($mail);

        return $mail;
    }

    public function test_the_confirmation_lists_the_coupon_and_every_other_total(): void
    {
        $order = $this->order();
        CheckoutService::sendOrderConfirmationEmail($order);

        $body = $this->sent('juan@example.com')->renderedBody;
        $read = preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('</td>', ' ', $body)), ENT_QUOTES));

        foreach (['Coupon (WELCOME) -' . store_money(100), 'Store credit -' . store_money(50), 'Subtotal ' . store_money(1000), store_money(150), 'Total ' . store_money(1000)] as $line) {
            $this->assertStringContainsString($line, $read);
        }
        $this->assertSame(1, substr_count($read, 'Coupon'));
        // The date, who it bills, each item's price, and the way back to the order.
        foreach (['Order Details', $order->created_at->format('F j, Y'), 'Maria Santos', '2 Narra St', 'Canvas Bag', store_money(500), 'View your order'] as $shown) {
            $this->assertStringContainsString($shown, $read);
        }
        $this->assertStringContainsString(route('account.orders.show', $order), $body);
        $this->assertDoesNotMatchRegularExpression('/\{(?!order_total\})[a-z_]+\}/', $body, 'Every placeholder is filled in.');
        $this->assertStringContainsString('Call {order_total} first', $body, 'A shopper\'s own words are never filled in.');
        $this->assertStringNotContainsString('<b>', $body);
    }

    public function test_the_store_alert_lists_them_too_and_its_subject_is_plain(): void
    {
        \App\Models\Store::firstOrCreate(['id' => 1], ['name' => 'Demo Store', 'code' => 'demo'])->update(['email' => 'shop@example.com']);
        StoreIdentity::flush();
        $order = $this->order();
        CheckoutService::sendAdminOrderNotification($order);

        $mail = $this->sent((string) StoreIdentity::email());
        $this->assertStringContainsString('Coupon (WELCOME)', $mail->renderedBody);
        $this->assertStringContainsString(route('admin.orders.show', $order), $mail->renderedBody);
        $this->assertStringContainsString("Juan D'Cruz", $mail->renderedSubject);
    }

    public function test_a_saved_template_takes_the_new_parts_and_keeps_the_rest(): void
    {
        $td = fn (string $text) => "<td style=\"width: 50.8%;\">{$text}</td>";
        $saved = '<p>Hi {customer_name}, salamat!</p>
<table style="margin: 16px 0;"><tbody><tr><td><p>Shipping Address</p><p>{shipping_address}</p></td></tr></tbody></table>
<p>{payment_details} {comment}</p>
<table><tbody><tr><td><p>Order Summary</p>{order_items}
<table style="margin-top: 12px;"><tbody><tr>' . $td('Subtotal:') . $td('{subtotal}') . '</tr><tr>' . $td('Shipping: ({shipping_method})') . $td('{shipping_cost}') . '</tr><tr>' . $td('Total') . $td('{order_total}') . '</tr></tbody></table>
</td></tr></tbody></table>
<p>Thank you,<br>{store_name}</p>';
        $template = EmailTemplate::where('slug', 'order_confirmation')->first();
        $template->update(['body' => $saved]);
        $own = str_replace('Total</td>', 'Total, VAT included</td>', $saved);
        EmailTemplate::where('slug', 'new_order_admin')->update(['body' => $own]);

        $migration = require database_path('migrations/2026_12_16_110000_list_every_total_in_the_order_emails.php');
        $migration->up();
        $once = $template->fresh()->body;
        $migration->up();

        $this->assertSame($once, $template->fresh()->body, 'Running it again adds nothing.');
        $this->assertStringContainsString('salamat!', $once);
        $this->assertStringNotContainsString('{subtotal}', $once);
        $this->assertMatchesRegularExpression('/\{order_details\}\s*<table style="margin: 16px 0;">.*\{shipping_address\}.*<\/table>\s*\{billing_details\}.*\{order_items\}\s*\{totals\}.*\{order_link\}<\/p>\s*<p>Thank you/s', $once);
        $this->assertStringContainsString('Total, VAT included', EmailTemplate::where('slug', 'new_order_admin')->value('body'), 'A totals table with words of its own is kept.');

        CheckoutService::sendOrderConfirmationEmail($this->order());
        $this->assertStringContainsString('Coupon (WELCOME)', $this->sent('juan@example.com')->renderedBody);
    }
}
