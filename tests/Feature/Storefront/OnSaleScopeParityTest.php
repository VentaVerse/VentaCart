<?php

namespace Tests\Feature\Storefront;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Support\Pricing\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The on-sale listing filter is the SQL form of the resolver's onSale(): for every product and
 * every group (and none), the scope and the resolver agree.
 */
class OnSaleScopeParityTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function product(string $price, array $variants = []): Product
    {
        $n = ++$this->n;
        $product = Product::create(['store_id' => 1, 'name' => "Demo {$n}", 'slug' => "demo-{$n}", 'sku' => "DEMO-00{$n}", 'price' => $price, 'quantity' => 5, 'is_active' => true, 'has_variants' => $variants !== []]);
        foreach ($variants as $i => [$variantPrice, $active]) {
            ProductVariant::create(['product_id' => $product->id, 'sku' => "DEMO-00{$n}-{$i}", 'price' => $variantPrice, 'quantity' => 5, 'is_active' => $active]);
        }

        return $product;
    }

    private function special(Product $product, array $attributes): void
    {
        ProductSpecial::create($attributes + ['product_id' => $product->id, 'price_type' => 'fixed', 'starts_at' => null, 'ends_at' => now()->addWeek()]);
    }

    public function test_the_scope_and_the_resolver_agree(): void
    {
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $retail = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $reseller = CustomerGroup::create(['store_id' => 1, 'name' => 'Reseller']);

        $this->special($this->product('100'), ['value' => 80]);
        $this->special($this->product('100'), ['value' => 100]);
        $this->special($this->product('100'), ['value' => 80, 'ends_at' => now()->subHour()]);
        $this->special($this->product('100'), ['value' => 80, 'starts_at' => now()->addDay()]);
        $this->special($this->product('100'), ['price_type' => 'percent', 'value' => 10]);
        $this->special($this->product('0'), ['price_type' => 'percent', 'value' => 10]);
        $this->special($this->product('100'), ['value' => 80, 'customer_group_id' => $reseller->id]);
        $this->special($this->product('100'), ['value' => 80, 'customer_group_id' => $retail->id]);

        $varied = $this->product('100', [['150', true], ['90', true]]);
        $this->special($varied, ['value' => 120, 'variation_id' => $varied->variants()->where('price', 150)->value('id')]);
        $above = $this->product('100', [['150', true]]);
        $this->special($above, ['value' => 160, 'variation_id' => $above->variants()->value('id')]);
        $off = $this->product('100', [['150', false]]);
        $this->special($off, ['value' => 120, 'variation_id' => $off->variants()->value('id')]);
        $percentOwn = $this->product('100', [['150', true]]);
        $this->special($percentOwn, ['price_type' => 'percent', 'value' => 5, 'variation_id' => $percentOwn->variants()->value('id'), 'customer_group_id' => $reseller->id]);
        $this->product('100');

        $resolver = app(PriceResolver::class);
        foreach ([null, $retail->id, $reseller->id] as $group) {
            $scope = Product::withoutGlobalScopes()->onSaleFor($group)->orderBy('id')->pluck('id')->all();
            $expected = Product::withoutGlobalScopes()->orderBy('id')->get()
                ->filter(fn (Product $product) => $resolver->onSale($product, $group))
                ->pluck('id')->values()->all();

            $this->assertSame($expected, $scope, 'group '.($group ?? 'none'));
        }

        // Spot checks, so the two cannot agree on nothing.
        $this->assertContains($varied->id, Product::withoutGlobalScopes()->onSaleFor(null)->pluck('id')->all());
        $this->assertNotContains($percentOwn->id, Product::withoutGlobalScopes()->onSaleFor($retail->id)->pluck('id')->all());
        $this->assertContains($percentOwn->id, Product::withoutGlobalScopes()->onSaleFor($reseller->id)->pluck('id')->all());
    }
}
