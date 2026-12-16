<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A refused product save shows the Variations and photos as they were typed, not as stored. */
class ProductRefusedSaveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function row(string $sku, string $key, array $more = []): array
    {
        return $more + ['sku' => $sku, 'value_keys' => [$key], 'modifier_sign' => '+', 'modifier_amount' => '0.00', 'price' => '1000.00',
            'quantity' => '1', 'weight' => '', 'cost_amount' => '', 'cost_additional' => '', 'is_active' => '1', 'image' => ''];
    }

    private function payload(array $more): array
    {
        return $more + ['store_id' => Store::first()->id, 'name' => 'Strap', 'price' => 1000, 'is_active' => 1, 'images_json' => '[]'];
    }

    private function product(): Product
    {
        $this->post(route('admin.products.store'), $this->payload([
            'variant_types' => [['name' => 'Color', 'values' => ['Blue', 'Red']]],
            'variants' => [$this->row('DEMO-001', '0_0'), $this->row('DEMO-002', '0_1')],
        ]))->assertSessionHasNoErrors();

        return Product::where('name', 'Strap')->firstOrFail();
    }

    public function test_an_edit_keeps_what_was_typed(): void
    {
        $product = $this->product();
        $ids = $product->variants()->orderBy('id')->pluck('id')->all();

        $page = $this->from(route('admin.products.edit', $product))->followingRedirects()->put(route('admin.products.update', $product), $this->payload([
            'name' => '',
            'images_json' => json_encode([['path' => 'catalog/Sale & more/50% #1.jpg'], ['path' => 'catalog/side.jpg']]),
            'variant_types' => [['name' => 'Color', 'values' => ['Navy', 'Red', 'Green']]],
            'variants' => [
                $this->row('DEMO-010', '0_0', ['id' => (string) $ids[0], 'modifier_sign' => '-', 'modifier_amount' => '50.00', 'quantity' => '7', 'cost_amount' => '300', 'is_active' => '0', 'image' => 'catalog/navy.jpg']),
                $this->row('DEMO-003', '0_2'),
            ],
        ]))->assertOk();

        $rows = $page->viewData('existingVariants');
        $this->assertSame(['Navy', 'Red', 'Green'], $page->viewData('existingTypes')[0]['values']);
        // The row that was removed stays removed, and the new one is there.
        $this->assertSame(['DEMO-010', 'DEMO-003'], array_column($rows, 'sku'));
        $this->assertSame(['Navy', 'Green'], array_column($rows, 'label'));
        $this->assertSame([$ids[0], null], array_column($rows, 'id'));
        $this->assertSame(['-', '50.00', '7', '300', false, 'catalog/navy.jpg'], [$rows[0]['modifier_sign'], $rows[0]['modifier_amount'], $rows[0]['quantity'], $rows[0]['cost_amount'], $rows[0]['is_active'], $rows[0]['image']]);
        $this->assertSame(['catalog/Sale & more/50% #1.jpg', 'catalog/side.jpg'], array_column($page->viewData('existingImages'), 'path'));

        // Nothing was stored by the refused save.
        $this->assertSame(['DEMO-001', 'DEMO-002'], $product->variants()->orderBy('id')->pluck('sku')->all());
    }

    public function test_variations_taken_off_stay_off(): void
    {
        $product = $this->product();

        $page = $this->from(route('admin.products.edit', $product))->followingRedirects()
            ->put(route('admin.products.update', $product), $this->payload(['name' => '']));

        $this->assertSame([], $page->viewData('existingVariants'));
        $this->assertSame([], $page->viewData('existingTypes'));
    }

    public function test_a_new_product_keeps_what_was_typed(): void
    {
        $page = $this->from(route('admin.products.create'))->followingRedirects()->post(route('admin.products.store'), $this->payload([
            'images_json' => json_encode([['path' => 'catalog/front.jpg']]),
            'variant_types' => [['name' => 'Color', 'values' => ['Blue', 'Red']], ['name' => 'Size', 'values' => ['S']]],
            'variants' => [$this->row('', '0_0', ['value_keys' => ['0_0', '1_0']]), $this->row('DEMO-002', '', ['value_keys' => ['0_1', '1_0']])],
        ]))->assertOk();

        $this->assertSame(['Blue / S', 'Red / S'], array_column($page->viewData('existingVariants'), 'label'));
        $this->assertSame(['catalog/front.jpg'], array_column($page->viewData('existingImages'), 'path'));
    }

    public function test_an_ordinary_visit_shows_the_stored_rows(): void
    {
        $page = $this->get(route('admin.products.edit', $this->product()))->assertOk();

        $this->assertSame(['DEMO-001', 'DEMO-002'], array_column($page->viewData('existingVariants'), 'sku'));
    }
}
