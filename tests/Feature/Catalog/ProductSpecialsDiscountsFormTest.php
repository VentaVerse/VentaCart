<?php

namespace Tests\Feature\Catalog;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\Store;
use App\Models\User;
use App\Support\Pricing\Http\PricingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product form's Specials & Discounts tab: specials for a time and always-on quantity
 * discounts, each for every customer group or one, saved with the product through the shared
 * pricing writer.
 */
class ProductSpecialsDiscountsFormTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $retail;

    private CustomerGroup $resellers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Manila']);

        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->retail = CustomerGroup::create(['store_id' => 1, 'name' => 'Default', 'is_default' => true]);
        $this->resellers = CustomerGroup::create(['store_id' => 1, 'name' => 'Resellers']);

        $this->actingAs(User::factory()->create());
    }

    private function product(): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1000, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    /** A save of the whole page, the tab's marker and digest included as the page posts them. */
    private function save(Product $product, array $extra): \Illuminate\Testing\TestResponse
    {
        $was = app(PricingForm::class)->storedDigests($product->id);

        return $this->from(route('admin.products.edit', $product))->put(route('admin.products.update', $product), array_merge([
            'store_id' => 1, 'name' => 'Demo Kettle', 'price' => 1000, 'is_active' => '1',
            PricingForm::MARKER => '1',
            PricingForm::WAS => $was['specials'].':'.$was['discounts'],
        ], $extra));
    }

    private function special(array $overrides = []): array
    {
        return $overrides + [
            'customer_group_id' => '', 'price_type' => 'percent', 'value' => '20',
            'starts_date' => '', 'starts_time' => '', 'ends_date' => '2026-12-31', 'ends_time' => '',
        ];
    }

    private function discount(array $overrides = []): array
    {
        return $overrides + [
            'customer_group_id' => '', 'min_quantity' => '1', 'price_type' => 'fixed', 'value' => '900',
        ];
    }

    public function test_saves_specials_and_discounts(): void
    {
        $product = $this->product();

        $this->save($product, [
            'specials' => [
                $this->special(['price_type' => 'fixed', 'value' => '800', 'starts_date' => '2026-12-01', 'starts_time' => '18:00']),
                $this->special(['customer_group_id' => (string) $this->resellers->id, 'value' => '30']),
            ],
            'discounts' => [
                $this->discount(['customer_group_id' => (string) $this->resellers->id, 'min_quantity' => '10', 'price_type' => 'percent', 'value' => '15']),
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        [$special, $group] = ProductSpecial::where('product_id', $product->id)->orderBy('id')->get()->all();
        $this->assertSame('fixed', $special->price_type);
        $this->assertSame('800.0000', $special->value);
        $this->assertSame('2026-12-01 18:00:00', $special->getRawOriginal('starts_at'));
        $this->assertSame('2026-12-31 23:59:59', $special->getRawOriginal('ends_at'));
        $this->assertNull($special->customer_group_id);
        $this->assertSame($this->resellers->id, $group->customer_group_id);

        $discount = ProductDiscount::where('product_id', $product->id)->sole();
        $this->assertSame($this->resellers->id, (int) $discount->customer_group_id);
        $this->assertSame(10, $discount->min_quantity);
        $this->assertSame('percent', $discount->price_type);
        $this->assertSame('15.0000', $discount->value);
        $this->assertNotNull($discount->created_by_name);
    }

    public function test_special_requires_end_date(): void
    {
        $product = $this->product();

        $this->save($product, ['specials' => [$this->special(['ends_date' => ''])]])
            ->assertSessionHasErrors(['specials.0.ends_at' => 'An end date is required.']);

        $this->assertSame(0, ProductSpecial::where('product_id', $product->id)->count());
    }

    public function test_percent_must_be_below_100(): void
    {
        $product = $this->product();

        $this->save($product, ['specials' => [$this->special(['value' => '100'])]])
            ->assertSessionHasErrors('specials.0.value');
        $this->save($product, ['discounts' => [$this->discount(['price_type' => 'percent', 'value' => '0'])]])
            ->assertSessionHasErrors('discounts.0.value');

        $this->save($product, ['specials' => [$this->special(['value' => '99.5'])]])
            ->assertSessionHasNoErrors();
        $this->assertSame('99.5000', ProductSpecial::where('product_id', $product->id)->sole()->value);
    }

    public function test_duplicate_discount_group_and_quantity_refused(): void
    {
        $product = $this->product();
        $group = (string) $this->resellers->id;

        $this->save($product, ['discounts' => [
            $this->discount(['customer_group_id' => $group, 'min_quantity' => '5']),
            $this->discount(['customer_group_id' => $group, 'min_quantity' => '5', 'value' => '850']),
        ]])->assertSessionHasErrors('discounts.1.min_quantity');
        $this->assertSame(0, ProductDiscount::where('product_id', $product->id)->count());

        $this->save($product, ['discounts' => [
            $this->discount(['customer_group_id' => $group, 'min_quantity' => '5']),
            $this->discount(['customer_group_id' => (string) $this->retail->id, 'min_quantity' => '5']),
            $this->discount(['customer_group_id' => '', 'min_quantity' => '5']),
        ]])->assertSessionHasNoErrors();
        $this->assertSame(3, ProductDiscount::where('product_id', $product->id)->count());
    }

    public function test_a_blank_minimum_means_1_and_an_empty_group_means_every_group(): void
    {
        $product = $this->product();

        $this->save($product, ['discounts' => [$this->discount(['min_quantity' => ''])]])->assertSessionHasNoErrors();

        $discount = ProductDiscount::where('product_id', $product->id)->sole();
        $this->assertNull($discount->customer_group_id);
        $this->assertSame(1, $discount->min_quantity);
    }

    public function test_edit_page_shows_specials_and_discounts_tab(): void
    {
        $product = $this->product();
        ProductSpecial::create(['product_id' => $product->id, 'price_type' => 'percent', 'value' => 20, 'ends_at' => '2026-12-31']);
        ProductDiscount::create(['product_id' => $product->id, 'customer_group_id' => $this->resellers->id, 'min_quantity' => 5, 'price_type' => 'fixed', 'value' => 900]);

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();

        $this->assertStringContainsString('Specials &amp; Discounts', $html);
        $this->assertStringContainsString('name="specials[0][value]"', $html);
        $this->assertStringContainsString('value="20"', $html);
        $this->assertStringContainsString('name="discounts[0][min_quantity]"', $html);
        $this->assertMatchesRegularExpression('/<option value=""\s*(selected)?\s*>Every group<\/option>/', $html);
        $this->assertStringContainsString('What buyers pay now', $html);
        $this->assertStringContainsString('data-pays="Resellers, 5 or more"', $html);
    }

    public function test_oversize_values_are_refused_with_a_row_message(): void
    {
        $product = $this->product();

        $this->save($product, ['specials' => [$this->special(['price_type' => 'fixed', 'value' => '123456789012'])]])
            ->assertSessionHasErrors('specials.0.value');
        $this->save($product, ['discounts' => [$this->discount(['min_quantity' => '4294967296'])]])
            ->assertSessionHasErrors('discounts.0.min_quantity');

        $this->assertSame(0, ProductDiscount::where('product_id', $product->id)->count());
    }

    public function test_removed_rows_stay_removed_after_a_refused_save(): void
    {
        $product = $this->product();
        ProductSpecial::create(['product_id' => $product->id, 'price_type' => 'fixed', 'value' => 800, 'ends_at' => '2026-12-31']);
        ProductDiscount::create(['product_id' => $product->id, 'customer_group_id' => null, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 900]);

        // Both rows removed, and a refused product field: the page comes back without them.
        $this->save($product, ['name' => '', 'specials' => [], 'discounts' => []])->assertSessionHasErrors('name');

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();
        $this->assertStringNotContainsString('value="800"', $html);
        $this->assertSame(1, ProductSpecial::where('product_id', $product->id)->count());
    }
}
