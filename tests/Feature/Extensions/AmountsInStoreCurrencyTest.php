<?php

namespace Tests\Feature\Extensions;

use App\Mail\TemplateMail;
use App\Models\Currency;
use App\Models\EmailTemplate;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use Extensions\Coupons\Models\Coupon;
use Extensions\Coupons\Services\CouponService;
use Extensions\Reviews\Models\Review;
use Extensions\ShippingFree\Models\FreeShippingRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A store that sells in dollars reads dollars, whatever an extension writes an amount in. */
class AmountsInStoreCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $manager = app(ExtensionManager::class);
        foreach (['shipping-free', 'coupons', 'reviews'] as $name) {
            $manager->install($name);
        }
        $manager->bootEnabled();
        Currency::query()->update(['is_default' => false]);
        Currency::updateOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'is_default' => true, 'is_active' => true]);
        app(ThemeService::class)->clearCache();
        app()->forgetInstance(ThemeService::class);
    }

    public function test_a_free_shipping_rules_minimum(): void
    {
        $this->assertSame('Min $1,500.00', (new FreeShippingRule(['min_order_total' => 1500]))->getConditionsSummary());
    }

    public function test_a_coupons_minimum(): void
    {
        Coupon::create(['code' => 'DEMO10', 'name' => 'Demo 10', 'type' => 'fixed', 'discount_value' => 10, 'min_order_total' => 1500, 'is_active' => true]);

        $this->assertSame('Minimum order total of $1,500.00 required.', app(CouponService::class)->validate('DEMO10', null, collect(), 100)->message);
    }

    public function test_the_reward_for_a_review_in_its_email_and_on_its_page(): void
    {
        Mail::fake();
        foreach (['coupon_enabled' => '1', 'coupon_type' => 'fixed', 'coupon_value' => '25'] as $key => $value) {
            Setting::updateOrCreate(['group' => 'reviews', 'key' => $key], ['value' => $value]);
        }
        EmailTemplate::updateOrCreate(['slug' => 'review_thankyou'], ['name' => 'Thank you', 'subject' => 'Thank you', 'body' => '<p>You get {discount_label} off</p>', 'is_active' => true]);
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10]);
        $review = Review::create(['product_id' => $product->id, 'token' => 'demo', 'name' => 'Juan Dela Cruz', 'email' => 'juan@example.com', 'rating' => 5, 'content' => 'Good', 'status' => 'pending']);

        $this->actingAs(User::factory()->create())->post(route('admin.reviews.approve', $review))->assertSessionHasNoErrors();

        Mail::assertSent(TemplateMail::class, fn (TemplateMail $mail) => str_contains($mail->renderedBody, 'You get $25.00 off'));

        $html = $this->get(route('admin.reviews.show', $review))->assertOk()->getContent();
        $this->assertStringContainsString('$25.00', $html);
        $this->assertStringNotContainsString('₱', $html);
    }
}
