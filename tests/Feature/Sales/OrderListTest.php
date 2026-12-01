<?php

namespace Tests\Feature\Sales;

use App\Models\Order;
use App\Models\OrderHistory;
use App\Models\OrderStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The order list and the order page, drawn with the admin UI kit: the header with New order,
 * the search, the status filter and the placed date range, the table with each order's menu,
 * the pager and the empty states; then one order with its lines and history beside the status
 * change, the customer and the addresses.
 */
class OrderListTest extends TestCase
{
    use RefreshDatabase;

    private OrderStatus $pending;

    private OrderStatus $shipped;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->pending = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1]);
        $this->shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        $this->actingAs(User::factory()->create());
    }

    private function order(array $attributes = []): Order
    {
        return Order::create([
            'store_id' => 1,
            'order_status_id' => $this->pending->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'phone' => '09170000001',
            'shipping_phone' => '09170000002',
            'billing_phone' => '09170000003',
            'subtotal' => 100,
            'total' => 100,
            ...$attributes,
        ]);
    }

    /** A user whose role holds only these permissions. */
    private function actingWith(array $slugs): void
    {
        $role = Role::create(['name' => 'Order Desk', 'slug' => 'order-desk']);
        $role->permissions()->sync(collect($slugs)->map(
            fn (string $slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'group' => strtok($slug, '.')])->id,
        ));
        $this->actingAs(User::factory()->role('order-desk')->create());
    }

    /** The rows' order ids, in the list's order. */
    private function rowIds(string $html): array
    {
        preg_match_all('/<tr data-order="(\d+)">/', $html, $m);

        return array_map('intval', $m[1]);
    }

    // ------------------------------------------------------------------ the list

    public function test_the_header_offers_new_order_and_the_tool_row_searches_and_filters(): void
    {
        $this->order();

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Orders</h1>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.orders.create'), '/') . '" class="btn btn--primary">.*?New order\s*<\/a>/s',
            $html,
        );
        $this->assertStringContainsString('<input class="input" type="search" name="search" value="" placeholder="Number, name, email or tracking"', $html);
        $this->assertStringContainsString('<select class="select" name="order_status_id">', $html);
        $this->assertStringContainsString('<option value="missing" >No status</option>', $html);
        $this->assertStringContainsString('<input class="input" type="date" name="from" value="">', $html);
        $this->assertStringContainsString('<input class="input" type="date" name="to" value="">', $html);
        $this->assertStringNotContainsString('Clear filters', $html);
    }

    public function test_each_row_shows_the_number_source_customer_placed_total_and_status(): void
    {
        $order = $this->order(['total' => 1234.5, 'order_status_name' => 'Shipped', 'order_status_id' => $this->shipped->id]);
        $staff = $this->order(['created_by' => auth()->id()]);

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $head);
        $this->assertSame(['Order', 'Customer', 'Placed', 'Total', 'Status'], array_values(array_filter(
            array_map(fn ($cell) => trim(strip_tags($cell)), explode('</th>', $head[1])),
            fn ($text) => $text !== '' && $text !== 'Actions',
        )));
        $this->assertMatchesRegularExpression('/<tr data-order="' . $order->id . '">\s*<td>\s*<a class="rowlink mono" href="'
            . preg_quote(route('admin.orders.show', $order), '/') . '">#' . $order->id . '<\/a>\s*<span class="osource">Storefront<\/span>/', $html);
        $this->assertMatchesRegularExpression('/<tr data-order="' . $staff->id . '">.*?<span class="osource">Admin<\/span>/s', $html);
        $this->assertStringContainsString('<td>Juan Dela Cruz</td>', $html);
        $this->assertStringContainsString('<td class="hide-phone"><span class="mono">' . $order->created_at->format('Y-m-d H:i') . '</span></td>', $html);
        $this->assertStringContainsString('1,234.50', $html);
        $this->assertStringContainsString('<span class="badge badge--info">Shipped</span>', $html);
    }

    public function test_the_list_shows_no_email_or_telephone(): void
    {
        $this->order();

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('juan@example.test', $html);
        $this->assertStringNotContainsString('09170000001', $html);
        $this->assertStringNotContainsString('09170000002', $html);
        $this->assertStringNotContainsString('09170000003', $html);
    }

    public function test_the_list_shows_no_cost_or_margin(): void
    {
        $this->order();

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-cost', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*(Cost|Margin)\s*</', $html);
    }

    public function test_the_row_menu_views_edits_and_deletes_behind_a_confirm(): void
    {
        $order = $this->order();

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Actions for order #' . $order->id . '"', $html);
        $this->assertMatchesRegularExpression('/href="' . preg_quote(route('admin.orders.show', $order), '/') . '"[^>]*>.*?View/s', $html);
        $this->assertMatchesRegularExpression('/href="' . preg_quote(route('admin.orders.edit', $order), '/') . '"[^>]*>.*?Edit/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.orders.destroy', $order), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete order #' . $order->id . '\?"/s',
            $html,
        );
        $this->assertStringNotContainsString('onclick', $html);
    }

    public function test_an_admin_who_may_only_view_orders_gets_no_new_edit_or_delete(): void
    {
        $order = $this->order();
        $this->actingWith(['orders.view']);

        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<tr data-order="' . $order->id . '">', $html);
        $this->assertStringNotContainsString('New order', $html);
        $this->assertStringNotContainsString(route('admin.orders.edit', $order), $html);
        $this->assertStringNotContainsString('Delete order #', $html);
    }

    public function test_the_search_finds_by_number_name_email_and_tracking(): void
    {
        $juan = $this->order(['tracking_number' => 'DEMO-TRACK-001']);
        $maria = $this->order(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test']);

        $this->assertSame([$juan->id], $this->rowIds($this->get(route('admin.orders.index', ['search' => (string) $juan->id]))->getContent()));
        $this->assertSame([$maria->id], $this->rowIds($this->get(route('admin.orders.index', ['search' => 'Maria Santos']))->getContent()));
        $this->assertSame([$maria->id], $this->rowIds($this->get(route('admin.orders.index', ['search' => 'maria@example.test']))->getContent()));
        $this->assertSame([$juan->id], $this->rowIds($this->get(route('admin.orders.index', ['search' => 'DEMO-TRACK-001']))->getContent()));
    }

    public function test_the_status_filter_keeps_its_choice_and_offers_clear_filters(): void
    {
        $pending = $this->order();
        $shipped = $this->order(['order_status_id' => $this->shipped->id]);

        $html = $this->get(route('admin.orders.index', ['order_status_id' => $this->shipped->id]))->assertOk()->getContent();

        $this->assertSame([$shipped->id], $this->rowIds($html));
        $this->assertStringContainsString('<option value="' . $this->shipped->id . '" selected>Shipped</option>', $html);
        $this->assertStringContainsString('Clear filters', $html);
        $this->assertNotContains($pending->id, $this->rowIds($html));
    }

    public function test_the_date_range_bounds_the_placed_day_on_both_ends(): void
    {
        $before = $this->order();
        $before->forceFill(['created_at' => Carbon::parse('2026-03-09 23:59:59')])->save();
        $first = $this->order();
        $first->forceFill(['created_at' => Carbon::parse('2026-03-10 00:00:00')])->save();
        $last = $this->order();
        $last->forceFill(['created_at' => Carbon::parse('2026-03-12 23:59:59')])->save();
        $after = $this->order();
        $after->forceFill(['created_at' => Carbon::parse('2026-03-13 00:00:00')])->save();

        $html = $this->get(route('admin.orders.index', ['from' => '2026-03-10', 'to' => '2026-03-12']))->assertOk()->getContent();

        $this->assertEqualsCanonicalizing([$first->id, $last->id], $this->rowIds($html));
        $this->assertStringContainsString('name="from" value="2026-03-10"', $html);
        $this->assertStringContainsString('name="to" value="2026-03-12"', $html);
    }

    public function test_a_date_that_is_not_a_date_is_ignored(): void
    {
        $order = $this->order();

        $html = $this->get(route('admin.orders.index', ['from' => 'yesterday', 'to' => '2026-02-31']))->assertOk()->getContent();

        $this->assertSame([$order->id], $this->rowIds($html));
        $this->assertStringContainsString('name="from" value=""', $html);
        $this->assertStringContainsString('name="to" value=""', $html);
    }

    public function test_the_pager_rows_choice_is_bounded_to_its_sizes(): void
    {
        foreach (range(1, 25) as $i) {
            $this->order();
        }

        $this->assertCount(20, $this->rowIds($this->get(route('admin.orders.index'))->getContent()));
        $this->assertCount(25, $this->rowIds($this->get(route('admin.orders.index', ['per' => 50]))->getContent()));
        $this->assertCount(20, $this->rowIds($this->get(route('admin.orders.index', ['per' => 7]))->getContent()));
    }

    public function test_a_store_with_no_orders_says_so_and_offers_new_order(): void
    {
        $html = $this->get(route('admin.orders.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<p class="empty__title">No orders</p>', $html);
        $this->assertMatchesRegularExpression('/<div class="empty__act">\s*<a href="' . preg_quote(route('admin.orders.create'), '/') . '" class="btn btn--primary">/', $html);
        $this->assertStringNotContainsString('class="ltools"', $html);
    }

    public function test_a_search_with_no_match_says_so_and_offers_clear_filters(): void
    {
        $this->order();

        $html = $this->get(route('admin.orders.index', ['search' => 'no-such-order']))->assertOk()->getContent();

        $this->assertStringContainsString('<p class="empty__title">No orders</p>', $html);
        $this->assertStringContainsString('No order matches these filters.', $html);
        $this->assertMatchesRegularExpression('/<div class="empty__act">\s*<a href="' . preg_quote(route('admin.orders.index'), '/') . '" class="btn btn--secondary">\s*Clear filters/s', $html);
        $this->assertStringContainsString('class="ltools"', $html);
        $this->assertSame([], $this->rowIds($html));
    }

    // ------------------------------------------------------------------ one order

    public function test_the_order_page_draws_the_agreed_shape(): void
    {
        $order = $this->order(['payment_method' => 'cod', 'tracking_number' => 'DEMO-TRACK-002', 'comment' => 'Ring the bell.']);
        $order->products()->create(['name' => 'Demo Mug', 'sku' => 'DEMO-001', 'price' => 50, 'quantity' => 2, 'total' => 100]);
        OrderHistory::create(['order_id' => $order->id, 'order_status_id' => $this->pending->id, 'comment' => 'Placed.']);

        $html = $this->get(route('admin.orders.show', $order))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Order #' . $order->id . '</h1>', $html);
        $this->assertSame(1, preg_match('~<div class="pform__main">(.*)<aside class="pform__side"[^>]*>(.*)</aside>~s', $html, $m));
        preg_match_all('/data-panel="([a-z-]+)"/', $m[1], $main);
        preg_match_all('/data-panel="([a-z-]+)"/', $m[2], $side);
        $this->assertSame(['lines', 'totals', 'history'], $main[1]);
        $this->assertSame(['status', 'customer', 'billing', 'shipping', 'payment', 'tracking', 'messages'], $side[1]);
        $this->assertStringContainsString('<span class="oname">Demo Mug</span>', $html);
        $this->assertStringContainsString('Cash on Delivery', $html);
        $this->assertStringContainsString('DEMO-TRACK-002', $html);
        $this->assertStringContainsString('Ring the bell.', $html);
        $this->assertStringContainsString('<p class="prewrap hist__note">Placed.</p>', $html);
        $this->assertMatchesRegularExpression('/href="' . preg_quote(route('admin.orders.edit', $order), '/') . '"[^>]*>.*?Edit/s', $html);
        $this->assertStringContainsString('data-confirm="Delete order #' . $order->id . '?"', $html);
        $this->assertStringContainsString('data-confirm="Delete this history entry?"', $html);
    }

    public function test_the_order_page_shows_no_cost_or_margin(): void
    {
        $order = $this->order();
        $order->products()->create(['name' => 'Demo Mug', 'sku' => 'DEMO-001', 'price' => 50, 'quantity' => 2, 'total' => 100]);

        $html = $this->get(route('admin.orders.show', $order))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-cost', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*(Cost|Margin|Profit)\s*</', $html);
    }

    public function test_an_order_marked_for_review_says_so_in_a_banner(): void
    {
        // Not mass assignable: the payment flows set it themselves.
        $order = $this->order();
        $order->forceFill(['review_reason' => 'The payment amount did not match.'])->save();

        $html = $this->get(route('admin.orders.show', $order))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div [^>]*class="banner banner--warn"[^>]*data-review[^>]*>.*?This order needs review.*?The payment amount did not match\..*?action="'
            . preg_quote(route('admin.orders.review.clear', $order), '/') . '"/s', $html);
    }

    public function test_an_admin_who_may_only_view_orders_sees_the_status_but_cannot_change_it(): void
    {
        $order = $this->order(['order_status_name' => 'Pending']);
        OrderHistory::create(['order_id' => $order->id, 'order_status_id' => $this->pending->id]);
        $this->actingWith(['orders.view']);

        $html = $this->get(route('admin.orders.show', $order))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span class="badge badge--warn" data-status-now(="data-status-now")?>Pending<\/span>/', $html);
        $this->assertStringNotContainsString('data-status-form', $html);
        $this->assertStringNotContainsString(route('admin.orders.edit', $order), $html);
        $this->assertStringNotContainsString('Delete this history entry', $html);
        $this->assertStringNotContainsString('Delete order #', $html);
    }

    public function test_the_order_form_shows_no_cost_and_its_notices_only_on_create(): void
    {
        $order = $this->order();

        $create = $this->get(route('admin.orders.create'))->assertOk()->getContent();
        $edit = $this->get(route('admin.orders.edit', $order))->assertOk()->getContent();

        foreach ([$create, $edit] as $html) {
            $this->assertStringNotContainsString('data-cost', $html);
            $this->assertDoesNotMatchRegularExpression('/>\s*(Cost|Margin)\s*</', $html);
        }
        $this->assertStringContainsString('name="notify_customer"', $create);
        $this->assertStringContainsString('name="notify_admin"', $create);
        $this->assertStringNotContainsString('name="notify_customer"', $edit);
        $this->assertStringNotContainsString('name="notify_admin"', $edit);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(route('admin.orders.index'), '/') . '"[^>]*data-cancel/', $create);
        $this->assertStringContainsString('data-discard', $edit);
    }
}
