<?php

namespace Tests\Feature\Storefront;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Store;
use App\Models\VariantType;
use App\Models\VariantTypeValue;
use App\Services\CartService;
use App\Support\CartLineState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A cart keeps every line until the shopper removes it or buys it. Each
 * line has one state, worked out in one place, and only lines that are
 * ticked and can be bought count towards the order.
 */
class CartLineStatesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Cart $cart;

    private Product $cable;

    private Product $shirt;

    private ProductVariant $small;

    private ProductVariant $large;

    private ProductVariant $medium;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $this->cart = Cart::create(['store_id' => 1, 'customer_id' => $this->customer->id]);

        $this->cable = Product::create([
            'store_id' => 1, 'name' => 'Demo Cable', 'slug' => 'demo-cable', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 10, 'is_active' => true, 'track_stock' => true, 'image' => 'catalog/cable.webp',
        ]);

        $this->shirt = Product::create([
            'store_id' => 1, 'name' => 'Demo Shirt', 'slug' => 'demo-shirt', 'sku' => 'DEMO-002',
            'price' => 300, 'quantity' => 20, 'is_active' => true, 'has_variants' => true, 'track_stock' => true,
            'image' => 'catalog/shirt.webp',
        ]);
        $type = VariantType::create(['product_id' => $this->shirt->id, 'name' => 'Size', 'sort_order' => 1]);
        [$this->small, $this->medium, $this->large] = collect([['S', 6, 300], ['M', 0, 300], ['L', 2, 350]])
            ->map(function ($row, $i) use ($type) {
                $value = VariantTypeValue::create(['variant_type_id' => $type->id, 'value' => $row[0], 'sort_order' => $i]);
                $variant = $this->shirt->variants()->create([
                    'sku' => 'DEMO-002-' . $row[0], 'price' => $row[2], 'quantity' => $row[1], 'is_active' => true,
                    'image' => 'catalog/shirt-' . strtolower($row[0]) . '.webp',
                ]);
                $variant->values()->attach($value->id);

                return $variant;
            })->all();

        $this->actingAs($this->customer, 'customer');
    }

    private function line(Product $product, ?ProductVariant $variant = null, int $quantity = 1, array $extra = []): CartItem
    {
        return $this->cart->items()->create($extra + [
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'name' => $product->name,
            'variant_label' => $variant ? $variant->fresh('values')->name : null,
            'price' => $variant ? $variant->price : $product->price,
            'quantity' => $quantity,
            'image' => $variant?->image ?: $product->image,
        ]);
    }

    private function stateOf(CartItem $line): string
    {
        $items = app(CartService::class)->getItems();

        return CartService::lineStates($items)[$line->id];
    }

    public function test_every_state(): void
    {
        $ok = $this->line($this->cable, null, 2);
        $short = $this->line($this->shirt, $this->large, 3);
        $out = $this->line($this->shirt, $this->medium);
        $off = $this->line($this->shirt, $this->small);
        $this->small->update(['is_active' => false]);

        $this->assertSame(CartLineState::OK, $this->stateOf($ok));
        $this->assertSame(CartLineState::SHORT, $this->stateOf($short));
        $this->assertSame(CartLineState::OUT, $this->stateOf($out));
        $this->assertSame(CartLineState::VARIATION, $this->stateOf($off));

        $this->cable->update(['is_active' => false]);
        $this->assertSame(CartLineState::GONE, $this->stateOf($ok));
    }

    public function test_stock_states_need_blocking_and_tracking(): void
    {
        $short = $this->line($this->shirt, $this->large, 3);

        Setting::create(['group' => 'checkout', 'key' => 'block_out_of_stock', 'value' => '0']);
        $this->assertSame(CartLineState::OK, $this->stateOf($short));

        Setting::where('key', 'block_out_of_stock')->update(['value' => '1']);
        $this->shirt->update(['track_stock' => false]);
        $this->assertSame(CartLineState::OK, $this->stateOf($short));
    }

    public function test_a_product_that_now_needs_a_variation_marks_a_plain_line(): void
    {
        $line = $this->line($this->cable);
        $this->cable->update(['has_variants' => true]);

        $this->assertSame(CartLineState::VARIATION, $this->stateOf($line));
    }

    public function test_deleting_a_product_keeps_its_line_as_gone(): void
    {
        $line = $this->line($this->cable, null, 2);

        $this->cable->delete();

        $kept = CartItem::find($line->id);
        $this->assertNotNull($kept, 'The line stays in the cart.');
        $this->assertNull($kept->product_id);
        $this->assertSame('catalog/cable.webp', $kept->image, 'Its saved picture is still shown.');
        $this->assertSame(CartLineState::GONE, $this->stateOf($kept));

        $presented = CartService::presentLines(app(CartService::class)->getItems())[0];
        $this->assertNull($presented['url'], 'A gone product has no page to link to.');
        $this->assertSame('Product unavailable', $presented['note']);
        $this->assertFalse($presented['selectable']);
        $this->assertFalse($presented['can_change_variation']);
    }

    public function test_deleting_a_variation_keeps_its_line_and_offers_another(): void
    {
        $line = $this->line($this->shirt, $this->small);

        $this->small->delete();

        $kept = CartItem::find($line->id);
        $this->assertNotNull($kept);
        $this->assertNull($kept->product_variant_id);
        $this->assertSame(CartLineState::VARIATION, $this->stateOf($kept));

        $presented = CartService::presentLines(app(CartService::class)->getItems())[0];
        $this->assertSame('Variation unavailable', $presented['note']);
        $this->assertTrue($presented['can_change_variation']);
        $this->assertSame(route('product.show', 'demo-shirt'), $presented['url']);
        $this->assertSame(300.0, $presented['price'], 'It keeps its price rather than the bare product price.');
    }

    public function test_only_ticked_buyable_lines_are_chosen(): void
    {
        $ok = $this->line($this->cable, null, 2);
        $unticked = $this->line($this->shirt, $this->small, 1, ['is_selected' => false]);
        $this->line($this->shirt, $this->medium);

        $service = app(CartService::class);

        $this->assertSame([$ok->id], $service->checkoutItems()->pluck('id')->all());
        $this->assertSame(1000.0, $service->getSubtotal());
        $this->assertSame(['count' => 4, 'subtotal' => 1000.0], $service->summary());
        $this->assertSame(4, $service->getCount(), 'The badge counts every line.');
        $this->assertFalse($unticked->fresh()->is_selected);
    }

    public function test_select_ticks_only_buyable_lines_of_this_cart(): void
    {
        $ok = $this->line($this->cable, null, 1, ['is_selected' => false]);
        $out = $this->line($this->shirt, $this->medium, 1, ['is_selected' => false]);

        $otherCart = Cart::create(['store_id' => 1, 'session_id' => 'other-session']);
        $foreign = $otherCart->items()->create([
            'product_id' => $this->cable->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 1, 'is_selected' => false,
        ]);

        app(CartService::class)->select([$ok->id, $out->id, $foreign->id], true);

        $this->assertTrue($ok->fresh()->is_selected);
        $this->assertFalse($out->fresh()->is_selected, 'A line that cannot be bought is not ticked.');
        $this->assertFalse($foreign->fresh()->is_selected, 'Another cart is never touched.');

        app(CartService::class)->select([$ok->id, $foreign->id], false);
        $this->assertFalse($ok->fresh()->is_selected);
        $this->assertFalse($foreign->fresh()->is_selected);
    }

    public function test_lowering_a_short_line_to_what_is_left_ticks_it(): void
    {
        $short = $this->line($this->shirt, $this->large, 3, ['is_selected' => false]);

        app(CartService::class)->update($short->id, 2);

        $this->assertSame(2, (int) $short->fresh()->quantity);
        $this->assertTrue($short->fresh()->is_selected);
    }

    public function test_changing_the_quantity_of_an_unticked_line_leaves_it_unticked(): void
    {
        $line = $this->line($this->cable, null, 1, ['is_selected' => false]);

        app(CartService::class)->update($line->id, 2);

        $this->assertFalse($line->fresh()->is_selected);
    }

    public function test_a_line_without_a_product_can_be_updated_and_removed(): void
    {
        $line = $this->line($this->cable, null, 1);
        $this->cable->delete();

        $updated = app(CartService::class)->update($line->id, 3);
        $this->assertSame(3, (int) $updated->quantity);
        $this->assertSame(500.0, (float) $updated->price);

        app(CartService::class)->remove($line->id);
        $this->assertNull(CartItem::find($line->id));
    }

    public function test_adding_a_product_already_in_the_cart_ticks_its_line(): void
    {
        $line = $this->line($this->cable, null, 1, ['is_selected' => false]);

        app(CartService::class)->add($this->cable->id, 1);

        $this->assertSame(2, (int) $line->fresh()->quantity);
        $this->assertTrue($line->fresh()->is_selected);
    }

    public function test_a_new_line_keeps_its_picture(): void
    {
        $item = app(CartService::class)->add($this->shirt->id, 1, $this->small->id);

        $this->assertSame('catalog/shirt-s.webp', $item->fresh()->getAttributes()['image']);
        $this->assertTrue($item->fresh()->is_selected);
    }

    public function test_changing_the_variation(): void
    {
        $line = $this->line($this->shirt, $this->small, 2, ['is_selected' => false]);
        DB::table('cart_items')->where('id', $line->id)->update(['placed_order_id' => 99]);

        $changed = app(CartService::class)->changeVariant($line->id, $this->large->id);

        $this->assertSame($line->id, $changed->id);
        $this->assertSame($this->large->id, (int) $changed->product_variant_id);
        $this->assertSame('L', $changed->variant_label);
        $this->assertSame('DEMO-002-L', $changed->sku);
        $this->assertSame('catalog/shirt-l.webp', $changed->getAttributes()['image']);
        $this->assertSame(350.0, (float) $changed->price);
        $this->assertSame(2, (int) $changed->quantity);
        $this->assertTrue($changed->is_selected);
        $this->assertNull($changed->placed_order_id, 'It no longer belongs to an order waiting for payment.');
    }

    public function test_changing_to_a_variation_already_in_the_cart_merges_the_lines(): void
    {
        $small = $this->line($this->shirt, $this->small, 2, ['is_selected' => false]);
        $large = $this->line($this->shirt, $this->large, 1, ['is_selected' => false]);

        $merged = app(CartService::class)->changeVariant($small->id, $this->large->id);

        $this->assertSame($large->id, $merged->id);
        $this->assertNull(CartItem::find($small->id));
        $this->assertSame(2, (int) $merged->quantity, 'Three asked for, two left: capped at the stock.');
        $this->assertTrue($merged->is_selected);
        $this->assertSame(1, $this->cart->items()->count());
    }

    public function test_a_merge_is_not_capped_when_the_store_sells_beyond_stock(): void
    {
        Setting::create(['group' => 'checkout', 'key' => 'block_out_of_stock', 'value' => '0']);
        $small = $this->line($this->shirt, $this->small, 2);
        $this->line($this->shirt, $this->large, 1);

        $merged = app(CartService::class)->changeVariant($small->id, $this->large->id);

        $this->assertSame(3, (int) $merged->quantity);
    }

    public function test_a_variation_of_another_product_is_refused(): void
    {
        $line = $this->line($this->shirt, $this->small);
        $other = Product::create([
            'store_id' => 1, 'name' => 'Demo Cap', 'slug' => 'demo-cap', 'sku' => 'DEMO-003',
            'price' => 200, 'quantity' => 5, 'is_active' => true, 'has_variants' => true,
        ]);
        $foreign = $other->variants()->create(['sku' => 'DEMO-003-A', 'price' => 200, 'quantity' => 5, 'is_active' => true]);

        $this->expectException(ValidationException::class);
        try {
            app(CartService::class)->changeVariant($line->id, $foreign->id);
        } finally {
            $this->assertSame($this->small->id, (int) $line->fresh()->product_variant_id);
        }
    }

    public function test_a_switched_off_or_sold_out_variation_is_refused(): void
    {
        $line = $this->line($this->shirt, $this->small);
        $this->large->update(['is_active' => false]);

        foreach ([$this->large->id, $this->medium->id] as $variantId) {
            try {
                app(CartService::class)->changeVariant($line->id, $variantId);
                $this->fail('The variation should have been refused.');
            } catch (ValidationException) {
                $this->assertSame($this->small->id, (int) $line->fresh()->product_variant_id);
            }
        }
    }

    public function test_signing_in_keeps_gone_lines_and_caps_nothing(): void
    {
        $guest = Cart::create(['store_id' => 1, 'session_id' => 'guest-session']);
        $guest->items()->create([
            'product_id' => $this->shirt->id, 'product_variant_id' => $this->large->id, 'name' => 'Demo Shirt',
            'variant_label' => 'L', 'price' => 350, 'quantity' => 2,
        ]);
        $gone = Product::create(['store_id' => 1, 'name' => 'Old Thing', 'slug' => 'old-thing', 'price' => 100, 'quantity' => 1, 'is_active' => true]);
        $guest->items()->create(['product_id' => $gone->id, 'name' => 'Old Thing', 'price' => 100, 'quantity' => 1, 'image' => 'catalog/old.webp']);
        $gone->delete();

        $this->line($this->shirt, $this->large, 1);

        app(CartService::class)->migrateGuestCart('guest-session', $this->customer);

        $lines = $this->cart->items()->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(3, (int) $lines[0]->quantity, 'Added together, not capped at the two left.');
        $this->assertNull($lines[1]->product_id);
        $this->assertSame('Old Thing', $lines[1]->name);
        $this->assertSame('catalog/old.webp', $lines[1]->getAttributes()['image']);
        $this->assertNull(Cart::find($guest->id));
    }

    public function test_the_migration_backfills_and_rolls_back(): void
    {
        $migration = include database_path('migrations/2026_12_18_100000_keep_cart_lines_and_choose_what_to_order.php');

        $waiting = Order::forceCreate(['store_id' => 1, 'customer_id' => $this->customer->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'subtotal' => 0, 'total' => 0]);
        $gone = $this->line($this->cable);
        $this->cable->delete();
        $migration->down();

        $this->assertNull(CartItem::find($gone->id), 'Rolling back removes lines without a product.');
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('cart_items', 'is_selected'));

        DB::table('product_images')->insert(['product_id' => $this->shirt->id, 'path' => 'catalog/gallery.webp', 'sort_order' => 0]);
        DB::table('products')->where('id', $this->shirt->id)->update(['image' => null]);
        $this->cart->forceFill(['placed_order_id' => $waiting->id])->save();
        $withVariant = DB::table('cart_items')->insertGetId(['cart_id' => $this->cart->id, 'product_id' => $this->shirt->id, 'product_variant_id' => $this->small->id, 'name' => 'Demo Shirt', 'price' => 300, 'quantity' => 1]);
        $plain = DB::table('cart_items')->insertGetId(['cart_id' => $this->cart->id, 'product_id' => $this->shirt->id, 'product_variant_id' => null, 'name' => 'Demo Shirt', 'price' => 300, 'quantity' => 1]);

        $migration->up();

        $this->assertSame('catalog/shirt-s.webp', DB::table('cart_items')->where('id', $withVariant)->value('image'));
        $this->assertSame('catalog/gallery.webp', DB::table('cart_items')->where('id', $plain)->value('image'));
        $this->assertSame($waiting->id, (int) DB::table('cart_items')->where('id', $plain)->value('placed_order_id'));
        $this->assertTrue((bool) DB::table('cart_items')->where('id', $plain)->value('is_selected'));

        // Running it again changes nothing.
        $migration->up();
        $this->assertSame(2, DB::table('cart_items')->count());

        $this->shirt->delete();
        $this->assertSame(2, DB::table('cart_items')->whereNull('product_id')->count(), 'Lines outlive their product again.');
    }

    public function test_a_paid_order_is_not_backfilled(): void
    {
        $migration = include database_path('migrations/2026_12_18_100000_keep_cart_lines_and_choose_what_to_order.php');
        $migration->down();

        $paid = Order::forceCreate(['store_id' => 1, 'customer_id' => $this->customer->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'subtotal' => 0, 'total' => 0, 'order_status_name' => 'Pending']);
        $this->cart->forceFill(['placed_order_id' => $paid->id])->save();
        $line = DB::table('cart_items')->insertGetId(['cart_id' => $this->cart->id, 'product_id' => $this->cable->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 1]);

        $migration->up();

        $this->assertNull(DB::table('cart_items')->where('id', $line)->value('placed_order_id'));
    }
}
