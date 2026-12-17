<?php

namespace Tests\Feature\Storefront;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\VariantType;
use App\Models\VariantTypeValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The cart's endpoints: ticking lines, the variation window's data, and
 * changing a line's variation. A line must be in the visitor's own cart,
 * and every write answers the cart as the server now sees it.
 */
class CartRoutesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Cart $cart;

    private Product $cable;

    private Product $shirt;

    /** @var array<string, ProductVariant> */
    private array $sizes = [];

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
            'price' => 500, 'quantity' => 10, 'is_active' => true, 'track_stock' => true,
        ]);
        $this->shirt = Product::create([
            'store_id' => 1, 'name' => 'Demo Shirt', 'slug' => 'demo-shirt', 'sku' => 'DEMO-002',
            'price' => 300, 'quantity' => 30, 'is_active' => true, 'has_variants' => true, 'track_stock' => true,
            'cost_amount' => 120,
        ]);
        $type = VariantType::create(['product_id' => $this->shirt->id, 'name' => 'Size', 'sort_order' => 1]);
        foreach ([['S', 20, true], ['M', 3, true], ['L', 0, true], ['XL', 9, false]] as $i => [$size, $qty, $active]) {
            $value = VariantTypeValue::create(['variant_type_id' => $type->id, 'value' => $size, 'sort_order' => $i]);
            $variant = $this->shirt->variants()->create([
                'sku' => 'DEMO-002-' . $size, 'price' => 300 + 10 * $i, 'quantity' => $qty, 'is_active' => $active,
                'cost_amount' => 100,
            ]);
            $variant->values()->attach($value->id);
            $this->sizes[$size] = $variant;
        }
    }

    private function line(Product $product, ?ProductVariant $variant = null, int $quantity = 1, array $extra = []): CartItem
    {
        return $this->cart->items()->create($extra + [
            'product_id' => $product->id, 'product_variant_id' => $variant?->id,
            'name' => $product->name, 'variant_label' => $variant ? $variant->fresh('values')->name : null,
            'price' => $variant ? $variant->price : $product->price, 'quantity' => $quantity,
        ]);
    }

    private function as()
    {
        return $this->actingAs($this->customer, 'customer');
    }

    private function foreignLine(): CartItem
    {
        $other = Cart::create(['store_id' => 1, 'session_id' => 'someone-else']);

        return $other->items()->create(['product_id' => $this->shirt->id, 'product_variant_id' => $this->sizes['S']->id, 'name' => 'Demo Shirt', 'price' => 300, 'quantity' => 1]);
    }

    public function test_ticking_and_unticking_answers_the_cart(): void
    {
        $cable = $this->line($this->cable, null, 2, ['is_selected' => false]);
        $shirt = $this->line($this->shirt, $this->sizes['S']);

        $this->as()->patchJson(route('cart.selection'), ['items' => [$cable->id], 'selected' => true])
            ->assertOk()
            ->assertJson(['success' => true, 'count' => 3, 'subtotal' => 1300])
            ->assertJsonPath('lines.0.selected', true)
            ->assertJsonPath('lines.0.state', 'ok');

        $this->as()->patchJson(route('cart.selection'), ['items' => [$cable->id, $shirt->id], 'selected' => false])
            ->assertOk()
            ->assertJson(['subtotal' => 0, 'count' => 3]);

        $this->assertFalse($cable->fresh()->is_selected);
        $this->assertFalse($shirt->fresh()->is_selected);
    }

    public function test_ticking_another_carts_line_is_forbidden(): void
    {
        $mine = $this->line($this->cable, null, 1, ['is_selected' => false]);
        $foreign = $this->foreignLine();
        $foreign->update(['is_selected' => false]);

        $this->as()->patchJson(route('cart.selection'), ['items' => [$mine->id, $foreign->id], 'selected' => true])->assertForbidden();

        $this->assertFalse($mine->fresh()->is_selected);
        $this->assertFalse($foreign->fresh()->is_selected);
    }

    public function test_selection_is_validated(): void
    {
        $this->line($this->cable);

        $this->as()->patchJson(route('cart.selection'), ['items' => [], 'selected' => true])->assertStatus(422);
        $this->as()->patchJson(route('cart.selection'), ['items' => ['x'], 'selected' => true])->assertStatus(422);
        $this->as()->patchJson(route('cart.selection'), ['items' => [1]])->assertStatus(422);
    }

    public function test_the_variation_window_data(): void
    {
        $line = $this->line($this->shirt, $this->sizes['S'], 2);

        $data = $this->as()->getJson(route('cart.variations', $line))->assertOk()->json('data');

        $this->assertSame('Demo Shirt', $data['name']);
        $this->assertSame(['id' => $line->id, 'variant_id' => $this->sizes['S']->id, 'quantity' => 2], $data['line']);
        $this->assertSame(['S', 'M', 'L'], array_column($data['types'][0]['values'], 'name'), 'A switched-off variation and its value are left out.');
        $this->assertSame([$this->sizes['S']->id, $this->sizes['M']->id, $this->sizes['L']->id], array_column($data['variants'], 'id'));

        $byId = collect($data['variants'])->keyBy('id');
        $this->assertSame(['stock' => 'in', 'left' => null], array_intersect_key($byId[$this->sizes['S']->id], ['stock' => 1, 'left' => 1]), 'Twenty left is just "in stock".');
        $this->assertSame(['stock' => 'low', 'left' => 3], array_intersect_key($byId[$this->sizes['M']->id], ['stock' => 1, 'left' => 1]));
        $this->assertSame('out', $byId[$this->sizes['L']->id]['stock']);
        $this->assertSame(310.0, (float) $byId[$this->sizes['M']->id]['price']);

        $json = json_encode($data);
        $this->assertStringNotContainsString('cost', $json);
        $this->assertStringNotContainsString('"quantity":20', $json);
    }

    public function test_the_variation_window_is_for_the_visitors_own_lines_with_variations(): void
    {
        $this->as()->getJson(route('cart.variations', $this->foreignLine()))->assertForbidden();

        $plain = $this->line($this->cable);
        $this->as()->getJson(route('cart.variations', $plain))->assertStatus(422)->assertJson(['success' => false]);

        $gone = $this->line($this->shirt, $this->sizes['M']);
        $this->shirt->update(['is_active' => false]);
        $this->as()->getJson(route('cart.variations', $gone))->assertStatus(422);
    }

    public function test_changing_a_variation_answers_the_cart(): void
    {
        $line = $this->line($this->shirt, $this->sizes['S'], 2, ['is_selected' => false]);

        $this->as()->patchJson(route('cart.variation', $line), ['variant_id' => $this->sizes['M']->id])
            ->assertOk()
            ->assertJson(['success' => true, 'line_id' => $line->id, 'merged' => false, 'count' => 2])
            ->assertJsonPath('lines.0.variant_label', 'M')
            ->assertJsonPath('lines.0.selected', true);
    }

    public function test_changing_to_a_variation_in_the_cart_merges(): void
    {
        $small = $this->line($this->shirt, $this->sizes['S'], 2);
        $medium = $this->line($this->shirt, $this->sizes['M'], 2);

        $this->as()->patchJson(route('cart.variation', $small), ['variant_id' => $this->sizes['M']->id])
            ->assertOk()
            ->assertJson(['line_id' => $medium->id, 'merged' => true, 'count' => 3]);

        $this->assertNull(CartItem::find($small->id));
    }

    public function test_a_foreign_variation_or_line_is_refused(): void
    {
        $line = $this->line($this->shirt, $this->sizes['S']);
        $cap = Product::create(['store_id' => 1, 'name' => 'Demo Cap', 'slug' => 'demo-cap', 'price' => 100, 'quantity' => 5, 'is_active' => true, 'has_variants' => true]);
        $capVariant = $cap->variants()->create(['sku' => 'CAP-1', 'price' => 100, 'quantity' => 5, 'is_active' => true]);

        $this->as()->patchJson(route('cart.variation', $line), ['variant_id' => $capVariant->id])->assertStatus(422);
        $this->as()->patchJson(route('cart.variation', $line), ['variant_id' => $this->sizes['XL']->id])->assertStatus(422);
        $this->as()->patchJson(route('cart.variation', $this->foreignLine()), ['variant_id' => $this->sizes['M']->id])->assertForbidden();

        $this->assertSame($this->sizes['S']->id, (int) $line->fresh()->product_variant_id);
    }

    public function test_adding_answers_the_line_it_made_or_grew(): void
    {
        $this->line($this->cable);

        $made = $this->as()->postJson(route('cart.add'), ['product_id' => $this->shirt->id, 'variant_id' => $this->sizes['S']->id])
            ->assertOk()->assertJsonPath('success', true);
        $line = CartItem::where('cart_id', $this->cart->id)->where('product_variant_id', $this->sizes['S']->id)->sole();
        $this->assertSame($line->id, $made->json('line_id'));
        $this->assertContains($line->id, array_column($made->json('lines'), 'id'));

        $grown = $this->as()->postJson(route('cart.add'), ['product_id' => $this->shirt->id, 'variant_id' => $this->sizes['S']->id, 'quantity' => 2])->assertOk();
        $this->assertSame($line->id, $grown->json('line_id'));
        $this->assertSame(3, $line->fresh()->quantity);
    }

    public function test_the_mini_cart_carries_each_lines_state(): void
    {
        $ok = $this->line($this->cable);
        $out = $this->line($this->shirt, $this->sizes['L']);
        $gone = $this->line($this->shirt, $this->sizes['XL']);

        $items = collect($this->as()->getJson(route('cart.mini'))->assertOk()->json('items'))->keyBy('id');

        $this->assertSame(['ok', true, null], [$items[$ok->id]['state'], $items[$ok->id]['selected'], $items[$ok->id]['note']]);
        $this->assertSame(route('product.show', 'demo-cable'), $items[$ok->id]['url']);
        $this->assertSame(['out', false, 'Out of stock'], [$items[$out->id]['state'], $items[$out->id]['selected'], $items[$out->id]['note']]);
        $this->assertSame(['variation', 'Variation unavailable'], [$items[$gone->id]['state'], $items[$gone->id]['note']]);
    }

    public function test_raising_a_quantity_stops_at_the_stock_but_lowering_a_short_line_works(): void
    {
        $line = $this->line($this->shirt, $this->sizes['M'], 1);

        $this->as()->patchJson(route('cart.update', $line), ['quantity' => 8])
            ->assertOk()
            ->assertJson(['quantity' => 3, 'available_stock' => 3]);

        $line->update(['quantity' => 6, 'is_selected' => false]);
        $this->as()->patchJson(route('cart.update', $line), ['quantity' => 5])->assertOk()->assertJson(['quantity' => 5]);
        $this->as()->patchJson(route('cart.update', $line), ['quantity' => 3])
            ->assertOk()
            ->assertJsonPath('lines.0.state', 'ok')
            ->assertJsonPath('lines.0.selected', true);
    }

    public function test_the_cart_page_keeps_what_older_themes_read(): void
    {
        $ok = $this->line($this->cable, null, 2);
        $out = $this->line($this->shirt, $this->sizes['L']);
        $gone = $this->line($this->shirt, $this->sizes['XL']);
        $this->line($this->shirt, $this->sizes['S'], 1, ['is_selected' => false]);

        $page = $this->as()->get(route('cart.index'))->assertOk();

        $this->assertCount(4, $page->viewData('items'));
        $this->assertSame(1000.0, $page->viewData('subtotal'));
        $this->assertSame([$out->id], $page->viewData('outOfStockIds'));
        $this->assertSame([$gone->id], $page->viewData('unavailableIds'));
        $this->assertTrue($page->viewData('hasOutOfStock'));
        $this->assertTrue($page->viewData('hasUnavailable'));
        $this->assertNull($page->viewData('cartGroups'));
        $this->assertSame('ok', $page->viewData('lineStates')[$ok->id]);
        $this->assertCount(4, $page->viewData('cartLines'));
    }

    public function test_a_browser_is_told_never_to_keep_a_copy_of_the_cart(): void
    {
        $line = $this->line($this->shirt, $this->sizes['S']);

        foreach (['/cart', '/cart/mini', "/cart/{$line->id}/variations"] as $url) {
            $response = $this->actingAs($this->customer, 'customer')->get($url)->assertOk();
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $url);
        }
    }
}
