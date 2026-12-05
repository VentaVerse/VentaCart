<?php

namespace Tests\Feature\Marketing;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\Reviews\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The review queue, one review's page and the review settings, drawn with the admin UI kit: the
 * status segments with their counts, the search, each row with Approve on a pending review and
 * the rest in its menu; the review page with Approve and Reject in the header and Delete in the
 * overflow menu; and the settings sheets. The writes are the same as before, except that
 * unchecking every customer group is now saved, and deleting a review from its own page returns
 * to the list.
 */
class ReviewAdminTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('reviews');
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
        $this->product = Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10]);
    }

    private function review(string $status, array $extra = []): Review
    {
        return Review::create(array_merge([
            'product_id' => $this->product->id,
            'token' => Str::random(32),
            'name' => 'Maria Santos',
            'email' => 'maria@example.test',
            'rating' => 4,
            'title' => 'Works well',
            'body' => 'Sounds great.',
            'status' => $status,
        ], $extra));
    }

    public function test_the_queue_shows_the_segments_the_rows_and_approve_on_a_pending_review(): void
    {
        $pending = $this->review('pending');
        $this->review('approved');

        $html = $this->get(route('admin.reviews.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Reviews</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 review waiting.</p>', $html);
        $this->assertMatchesRegularExpression('/data-tab="pending">\s*Pending<span class="seg__count seg__count--warn">1<\/span>/', $html);
        $this->assertMatchesRegularExpression('/aria-current="true"\s+data-tab="pending"/', $html);
        $this->assertStringContainsString('href="'.route('admin.reviews.settings').'"', $html);
        $this->assertStringContainsString('placeholder="Product, customer or title"', $html);
        $this->assertSame(1, preg_match_all('/<tr data-review="/', $html));
        $this->assertStringContainsString('role="img" aria-label="4 of 5"', $html);
        $this->assertMatchesRegularExpression('/action="'.preg_quote(route('admin.reviews.approve', $pending), '/').'">\s*<input[^>]+>\s*<button type="submit" class="btn btn--secondary btn--row" data-approve/', $html);
        $this->assertStringContainsString('action="'.route('admin.reviews.reject', $pending).'"', $html);
        $this->assertStringContainsString('data-confirm="Delete this review?"', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);

        // An approved review has no Approve or Reject on the list.
        $html = $this->get(route('admin.reviews.index', ['tab' => 'approved']))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-approve', $html);
        $this->assertStringNotContainsString('/reject"', $html);
    }

    public function test_search_narrows_the_queue_and_an_empty_tab_says_so(): void
    {
        $this->review('pending', ['title' => 'Works well']);
        $this->review('pending', ['title' => 'Too loud', 'name' => 'Juan Dela Cruz']);

        $html = $this->get(route('admin.reviews.index', ['search' => 'loud']))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/<tr data-review="/', $html));
        $this->assertStringContainsString('Clear search', $html);

        $this->get(route('admin.reviews.index', ['tab' => 'rejected']))->assertOk()->assertSee('No rejected reviews');
        $this->get(route('admin.reviews.index', ['search' => ['not', 'a', 'string']]))->assertOk();
    }

    public function test_the_review_page_has_approve_and_reject_in_the_header_and_delete_in_the_menu(): void
    {
        $review = $this->review('pending', ['is_verified_purchase' => true]);

        $html = $this->get(route('admin.reviews.show', $review))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Demo Pedal</h1>', $html);
        $this->assertStringContainsString('By Maria Santos (maria@example.test).', $html);
        $this->assertMatchesRegularExpression('/<button type="submit" class="btn btn--primary" data-approve/', $html);
        $this->assertStringContainsString('data-reject', $html);
        $this->assertMatchesRegularExpression('/id="review-more".*?action="'.preg_quote(route('admin.reviews.destroy', $review), '/').'"/s', $html);
        $this->assertStringContainsString('Verified purchase', $html);
        $this->assertStringContainsString('Sounds great.', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $review->update(['status' => 'approved', 'published_at' => now()]);
        $html = $this->get(route('admin.reviews.show', $review))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-approve', $html);
        $this->assertStringContainsString('Published', $html);
    }

    public function test_deleting_from_the_review_page_returns_to_its_list(): void
    {
        $review = $this->review('approved');

        $this->from(route('admin.reviews.show', $review))
            ->delete(route('admin.reviews.destroy', $review))
            ->assertRedirect(route('admin.reviews.index', ['tab' => 'approved']));
        $this->assertModelMissing($review);

        $other = $this->review('pending');
        $from = route('admin.reviews.index', ['tab' => 'pending', 'search' => 'works']);
        $this->from($from)->delete(route('admin.reviews.destroy', $other))->assertRedirect($from);
    }

    public function test_the_settings_page_saves_and_unchecking_every_group_is_kept(): void
    {
        $retail = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail']);
        $wholesale = CustomerGroup::create(['store_id' => 1, 'name' => 'Wholesale']);

        $html = $this->get(route('admin.reviews.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Review settings</h1>', $html);
        $this->assertStringContainsString('id="review-settings-form"', $html);
        $this->assertStringContainsString('name="settings[review_customer_groups][]" value=""', $html);
        $this->assertStringContainsString('href="'.route('admin.reviews.index').'"', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $post = fn (array $groups) => $this->post(route('admin.settings.update'), [
            'group' => 'reviews',
            '_redirect' => route('admin.reviews.settings'),
            'settings' => ['enabled' => '1', 'trigger_delay_days' => '5', 'review_customer_groups' => $groups],
        ])->assertRedirect(route('admin.reviews.settings'));

        $post(['', (string) $retail->id]);
        $html = $this->get(route('admin.reviews.settings'))->getContent();
        $this->assertMatchesRegularExpression('/name="settings\[review_customer_groups\]\[\]" value="'.$retail->id.'"[^>]*\schecked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="settings\[review_customer_groups\]\[\]" value="'.$wholesale->id.'"[^>]*\schecked/', $html);
        $this->assertStringContainsString('value="5"', $html);

        $post(['']);
        $saved = json_decode(Setting::where('group', 'reviews')->where('key', 'review_customer_groups')->value('value'), true);
        $this->assertSame([], array_values(array_filter((array) $saved)));
        $this->assertDoesNotMatchRegularExpression('/name="settings\[review_customer_groups\]\[\]" value="'.$retail->id.'"[^>]*\schecked/', $this->get(route('admin.reviews.settings'))->getContent());
    }

    public function test_the_empty_group_marker_does_not_limit_review_requests(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $status = \App\Models\OrderStatus::create(['store_id' => 1, 'name' => 'Complete', 'sort_order' => 1]);
        foreach (['enabled' => '1', 'trigger_status_id' => (string) $status->id, 'trigger_delay_days' => '7', 'review_customer_groups' => json_encode([''])] as $key => $value) {
            Setting::updateOrCreate(['group' => 'reviews', 'key' => $key], ['value' => $value]);
        }
        $group = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail']);
        $customer = Customer::create(['store_id' => 1, 'customer_group_id' => $group->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret', 'enabled' => true]);
        $order = \App\Models\Order::create(['store_id' => 1, 'customer_id' => $customer->id, 'order_status_id' => $status->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'subtotal' => 10, 'shipping_cost' => 0, 'total' => 10]);
        \App\Models\OrderProduct::create(['order_id' => $order->id, 'product_id' => $this->product->id, 'name' => 'Demo Pedal', 'price' => 10, 'quantity' => 1, 'total' => 10]);
        $history = \App\Models\OrderHistory::create(['order_id' => $order->id, 'order_status_id' => $status->id]);
        $history->forceFill(['created_at' => now()->subDays(10)])->save();

        // The extension's command is registered when it boots, after the console kernel has
        // loaded its commands, so it is added here.
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->registerCommand($this->app->make(\Extensions\Reviews\Console\SendReviewRequests::class));
        $this->artisan('review:send')->assertSuccessful();

        // The marker is not a group, so the order still gets its request.
        $this->assertTrue(Review::where('order_id', $order->id)->where('product_id', $this->product->id)->exists());
    }
}
