<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product form's save keeps each Variation's id by matching every posted row on its id,
 * then its SKU, then its option values. The page posts the id of the stored Variation a row
 * was drawn from; a row without one (added on the page, or posted by an older page) is
 * matched by SKU and then by option values.
 */
class VariationMatchOnSaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(User::factory()->create());
    }

    private function product(string $sku = 'DEMO-001', string $slug = 'demo-strap'): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => 'Demo Strap', 'slug' => $slug,
            'sku' => $sku, 'price' => 1000, 'quantity' => 0, 'has_variants' => true,
        ]);
    }

    /** Posts a save with the color values given (default Red, Blue, Green) and these rows. */
    private function save(Product $product, array $rows, array $values = ['Red', 'Blue', 'Green'])
    {
        return $this->put(route('admin.products.update', $product), [
            'store_id' => 1, 'name' => 'Demo Strap', 'sku' => $product->sku, 'price' => 1000, 'is_active' => 1,
            'variant_types' => [['name' => 'Color', 'values' => $values]],
            'variants' => $rows,
        ]);
    }

    private function row(string $sku, string $key, array $overrides = []): array
    {
        return array_merge([
            'sku' => $sku, 'value_keys' => [$key], 'modifier_sign' => '+',
            'modifier_amount' => '0.00', 'quantity' => 1, 'is_active' => '1',
        ], $overrides);
    }

    /** Red, Blue and Green, saved through the form; their ids by color. */
    private function threeColors(Product $product): array
    {
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0'),
            $this->row('DEMO-001-BLUE', '0_1'),
            $this->row('DEMO-001-GREEN', '0_2'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return [
            'red' => ProductVariant::where('sku', 'DEMO-001-RED')->sole()->id,
            'blue' => ProductVariant::where('sku', 'DEMO-001-BLUE')->sole()->id,
            'green' => ProductVariant::where('sku', 'DEMO-001-GREEN')->sole()->id,
        ];
    }

    private function idsBySku(Product $product): array
    {
        return ProductVariant::where('product_id', $product->id)->orderBy('id')->pluck('id', 'sku')->all();
    }

    private function colorOf(int $variationId): string
    {
        return ProductVariant::with('values')->findOrFail($variationId)->values->pluck('value')->implode(' / ');
    }

    public function test_variations_stored_without_a_sku_keep_their_ids_and_rules_across_two_saves(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        // Variations brought in without a SKU (an import), each with its own cost, special
        // and quantity discount.
        ProductVariant::whereKey(array_values($ids))->update(['sku' => '']);
        foreach ($ids as $id) {
            $variation = ProductVariant::findOrFail($id);
            $variation->cost_amount = '450';
            $variation->save();
            ProductSpecial::create(['product_id' => $product->id, 'variation_id' => $id, 'price_type' => 'fixed', 'value' => '900']);
            ProductDiscount::create(['product_id' => $product->id, 'variation_id' => $id, 'min_quantity' => 3, 'price_type' => 'fixed', 'value' => '800']);
        }

        // The merchant fills in the SKUs. The page posts each row's id and leaves the cost
        // boxes out here, so a stored cost can only survive on the same row.
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $ids['red'], 'quantity' => 5]),
            $this->row('DEMO-001-BLUE', '0_1', ['id' => $ids['blue']]),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            ['DEMO-001-RED' => $ids['red'], 'DEMO-001-BLUE' => $ids['blue'], 'DEMO-001-GREEN' => $ids['green']],
            $this->idsBySku($product),
        );

        // A second save, from a page that posts no ids at all: SKU carries them now.
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['quantity' => 6]),
            $this->row('DEMO-001-BLUE', '0_1'),
            $this->row('DEMO-001-GREEN', '0_2'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            ['DEMO-001-RED' => $ids['red'], 'DEMO-001-BLUE' => $ids['blue'], 'DEMO-001-GREEN' => $ids['green']],
            $this->idsBySku($product),
        );
        $this->assertSame(6, ProductVariant::findOrFail($ids['red'])->quantity);
        foreach ($ids as $id) {
            $this->assertSame('450.0000', ProductVariant::findOrFail($id)->cost_amount, 'the cost stays on its Variation');
            $this->assertSame(1, ProductSpecial::where('variation_id', $id)->count(), 'the special stays on its Variation');
            $this->assertSame(1, ProductDiscount::where('variation_id', $id)->count(), 'the discount stays on its Variation');
        }
    }

    public function test_variations_without_a_sku_and_without_an_id_are_matched_by_their_option_values(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);
        ProductVariant::whereKey(array_values($ids))->update(['sku' => '']);

        // A page that posts no ids, with SKUs typed fresh: only the option values can say
        // which stored Variation each row is.
        $this->save($product, [
            $this->row('DEMO-001-R', '0_0'),
            $this->row('DEMO-001-B', '0_1'),
            $this->row('DEMO-001-G', '0_2'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            ['DEMO-001-R' => $ids['red'], 'DEMO-001-B' => $ids['blue'], 'DEMO-001-G' => $ids['green']],
            $this->idsBySku($product),
        );
    }

    public function test_reordering_the_rows_keeps_every_id(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        // The values are listed in another order too, so every position on the page moves.
        $this->save($product, [
            $this->row('DEMO-001-GREEN', '0_0', ['id' => $ids['green']]),
            $this->row('DEMO-001-RED', '0_2', ['id' => $ids['red']]),
            $this->row('DEMO-001-BLUE', '0_1', ['id' => $ids['blue']]),
        ], ['Green', 'Blue', 'Red'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            ['DEMO-001-RED' => $ids['red'], 'DEMO-001-BLUE' => $ids['blue'], 'DEMO-001-GREEN' => $ids['green']],
            $this->idsBySku($product),
        );
        $this->assertSame('Red', $this->colorOf($ids['red']));
        $this->assertSame('Green', $this->colorOf($ids['green']));

        // And from a page that posts no ids.
        $this->save($product, [
            $this->row('DEMO-001-BLUE', '0_1'),
            $this->row('DEMO-001-GREEN', '0_2'),
            $this->row('DEMO-001-RED', '0_0'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(
            ['DEMO-001-RED' => $ids['red'], 'DEMO-001-BLUE' => $ids['blue'], 'DEMO-001-GREEN' => $ids['green']],
            $this->idsBySku($product),
        );
    }

    public function test_renaming_a_value_on_the_page_keeps_the_id_the_row_carries(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        // Blue is renamed Navy in place: the row keeps its position, its id and its SKU.
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $ids['red']]),
            $this->row('DEMO-001-BLUE', '0_1', ['id' => $ids['blue']]),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
        ], ['Red', 'Navy', 'Green'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Navy', $this->colorOf($ids['blue']));
        $this->assertCount(3, $this->idsBySku($product));
    }

    public function test_a_changed_value_on_a_row_without_an_id_keeps_the_id_through_its_sku(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0'),
            $this->row('DEMO-001-BLUE', '0_1'),
            $this->row('DEMO-001-GREEN', '0_2'),
        ], ['Red', 'Navy', 'Green'])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($ids['blue'], ProductVariant::where('sku', 'DEMO-001-BLUE')->sole()->id);
        $this->assertSame('Navy', $this->colorOf($ids['blue']));
    }

    public function test_a_changed_value_with_a_new_sku_and_no_id_is_a_new_variation_for_that_row_only(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        // Nothing ties the Navy row to Blue: no id, another SKU, other values. Blue goes, Navy
        // is new, and Red and Green are untouched.
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $ids['red']]),
            $this->row('DEMO-001-NAVY', '0_1'),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
        ], ['Red', 'Navy', 'Green'])->assertSessionHasNoErrors()->assertRedirect();

        $after = $this->idsBySku($product);
        $this->assertSame($ids['red'], $after['DEMO-001-RED']);
        $this->assertSame($ids['green'], $after['DEMO-001-GREEN']);
        $this->assertArrayNotHasKey('DEMO-001-BLUE', $after);
        $this->assertNotContains($after['DEMO-001-NAVY'], array_values($ids));
        $this->assertNull(ProductVariant::find($ids['blue']));
    }

    public function test_removing_a_row_removes_only_that_variation(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);
        ProductSpecial::create(['product_id' => $product->id, 'variation_id' => $ids['red'], 'price_type' => 'fixed', 'value' => '900']);

        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $ids['red']]),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(['DEMO-001-RED' => $ids['red'], 'DEMO-001-GREEN' => $ids['green']], $this->idsBySku($product));
        $this->assertNull(ProductVariant::find($ids['blue']));
        $this->assertSame(1, ProductSpecial::where('variation_id', $ids['red'])->count());
    }

    public function test_a_row_removed_and_added_back_in_one_save_keeps_its_id(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);
        ProductSpecial::create(['product_id' => $product->id, 'variation_id' => $ids['blue'], 'price_type' => 'fixed', 'value' => '900']);

        // Blue was removed on the page and comes back with the values changed: its row is
        // drawn fresh, with no id and a SKU typed anew. Same option values, so same Variation.
        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $ids['red']]),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
            $this->row('DEMO-001-BLUE-2', '0_1'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($ids['blue'], ProductVariant::where('sku', 'DEMO-001-BLUE-2')->sole()->id);
        $this->assertSame(1, ProductSpecial::where('variation_id', $ids['blue'])->count());
        $this->assertCount(3, $this->idsBySku($product));
    }

    public function test_an_id_of_another_products_variation_is_ignored(): void
    {
        $other = $this->product('DEMO-002', 'demo-strap-two');
        $this->save($other, [$this->row('DEMO-002-RED', '0_0')])->assertSessionHasNoErrors()->assertRedirect();
        $foreign = ProductVariant::where('sku', 'DEMO-002-RED')->sole();

        $product = $this->product();
        $ids = $this->threeColors($product);

        $this->save($product, [
            $this->row('DEMO-001-RED', '0_0', ['id' => $foreign->id]),
            $this->row('DEMO-001-BLUE', '0_1', ['id' => $ids['blue']]),
            $this->row('DEMO-001-GREEN', '0_2', ['id' => $ids['green']]),
        ])->assertSessionHasNoErrors()->assertRedirect();

        // The row went on to its SKU and found Red; the other product's Variation is untouched.
        $this->assertSame($ids['red'], ProductVariant::where('sku', 'DEMO-001-RED')->sole()->id);
        $foreign->refresh();
        $this->assertSame($other->id, $foreign->product_id);
        $this->assertSame('DEMO-002-RED', $foreign->sku);
    }

    public function test_the_edit_page_carries_each_variations_id(): void
    {
        $product = $this->product();
        $ids = $this->threeColors($product);

        $this->get(route('admin.products.edit', $product))
            ->assertOk()
            ->assertSee('"id":' . $ids['blue'], false);
    }
}
