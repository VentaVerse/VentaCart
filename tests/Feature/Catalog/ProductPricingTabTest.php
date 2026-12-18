<?php

namespace Tests\Feature\Catalog;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Support\Pricing\Http\PricingForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricingUser;
use Tests\TestCase;

/**
 * The store's product page with the shared Specials & Discounts tab: who may change it, what a
 * stale or read-only post gets, and how it saves beside the product's own fields.
 */
class ProductPricingTabTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Manila']);
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $this->product = Product::create([
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1000, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    private function was(): string
    {
        $digests = app(PricingForm::class)->storedDigests($this->product->id);

        return $digests['specials'].':'.$digests['discounts'];
    }

    private function save(array $extra, ?User $user = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($user ?? User::factory()->create())
            ->from(route('admin.products.edit', $this->product))
            ->put(route('admin.products.update', $this->product), array_merge([
                'store_id' => 1, 'name' => 'Demo Kettle', 'price' => 1000, 'is_active' => '1',
                PricingForm::MARKER => '1', PricingForm::WAS => $this->was(),
            ], $extra));
    }

    private function discountRow(array $row = []): array
    {
        return $row + ['customer_group_id' => '', 'min_quantity' => '1', 'price_type' => 'fixed', 'value' => '900'];
    }

    public function test_a_reader_sees_the_tab_as_fields(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 900]);

        $html = $this->actingAs(PricingUser::with([]))->get(route('admin.products.edit', $this->product))->assertOk()->getContent();

        // Read shows every control; the save is refused (below).
        $this->assertDoesNotMatchRegularExpression('/<fieldset class="pform-lock"\s+disabled/', $html);
        $this->assertStringContainsString('name="_pricing"', $html);
    }

    public function test_a_post_from_an_admin_who_may_not_edit_is_refused_whole(): void
    {
        $viewer = PricingUser::with([]);

        // The route asks products.edit before the page's own check does.
        $this->save(['discounts' => [$this->discountRow()]], $viewer)->assertRefused();

        $this->assertSame(0, ProductDiscount::count());
    }

    public function test_a_page_drawn_before_another_save_is_refused(): void
    {
        $stale = $this->was();
        ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 950]);

        $this->save([PricingForm::WAS => $stale, 'discounts' => [$this->discountRow()]])
            ->assertSessionHasErrors(['pricing' => PricingForm::STALE]);

        $this->assertSame(['950.0000'], ProductDiscount::pluck('value')->all());
    }

    public function test_a_save_that_never_touched_the_tab_writes_no_rules(): void
    {
        $row = ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 2, 'price_type' => 'fixed', 'value' => 900]);
        $posted = app(PricingForm::class)->storedRows('discounts', $this->product->id);

        $this->save(['name' => 'Demo Kettle Two', 'discounts' => array_map(fn ($r) => array_diff_key($r, ['id' => 1]), $posted)])
            ->assertSessionHasNoErrors();

        $this->assertSame([$row->id], ProductDiscount::pluck('id')->all());
        $this->assertSame('Demo Kettle Two', $this->product->fresh()->name);
    }

    public function test_a_row_for_a_variation_removed_in_the_same_save_is_refused_on_its_row(): void
    {
        $this->product->update(['has_variants' => true]);
        $red = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 1000, 'quantity' => 5, 'is_active' => true]);

        $this->save([
            'variant_types' => [],
            'discounts' => [3 => $this->discountRow(['variation_id' => (string) $red->id])],
        ])->assertSessionHasErrors(['discounts.3.variation_id' => "That Variation is not one of this product's Variations."]);

        $this->assertTrue(ProductVariant::whereKey($red->id)->exists(), 'The whole save rolled back.');
    }

    public function test_a_rule_that_never_applies_is_saved_with_a_warning(): void
    {
        $this->save(['discounts' => [$this->discountRow(['value' => '1200'])]])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('pricing_warnings');

        $html = $this->get(route('admin.products.edit', $this->product))->getContent();
        $this->assertStringContainsString('1200.00 is not below the regular price 1000.00, so it never applies.', $html);
    }

    public function test_a_variation_column_and_its_own_rows(): void
    {
        $this->product->update(['has_variants' => true]);
        $red = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 1000, 'quantity' => 5, 'is_active' => true]);
        ProductSpecial::create(['product_id' => $this->product->id, 'variation_id' => $red->id, 'price_type' => 'fixed', 'value' => 700, 'ends_at' => now()->addWeek()]);

        $html = $this->actingAs(User::factory()->create())->get(route('admin.products.edit', $this->product))->assertOk()->getContent();

        $this->assertStringContainsString('Every Variation', $html);
        $this->assertStringContainsString('name="specials[0][variation_id]"', $html);
        $this->assertStringContainsString('Edit Variations', $html);
    }

    public function test_the_add_page_saves_rows_with_the_new_product(): void
    {
        $this->actingAs(PricingUser::make())->post(route('admin.products.store'), [
            'store_id' => 1, 'name' => 'Demo Lamp', 'price' => 500, 'is_active' => '1',
            PricingForm::MARKER => '1',
            'specials' => [['price_type' => 'percent', 'value' => '10', 'ends_date' => '2026-12-31']],
        ])->assertSessionHasNoErrors();

        $lamp = Product::where('name', 'Demo Lamp')->sole();
        $this->assertSame(1, $lamp->specials()->count());
        $this->assertSame('Juan Dela Cruz', $lamp->specials()->value('created_by_name'));
    }
}
