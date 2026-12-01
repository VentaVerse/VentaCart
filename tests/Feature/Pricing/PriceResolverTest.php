<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceCandidate;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\ResolvedPrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The lowest of the regular price, running specials and qualifying discounts. */
class PriceResolverTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    private int $default;

    private int $reseller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
        $this->default = PricingRows::group('Retail', true);
        $this->reseller = PricingRows::group('Reseller');
    }

    private function assertPrice(string $price, ?string $source, ResolvedPrice $resolved): void
    {
        $this->assertSame($price, $resolved->price);
        $this->assertSame($source, $resolved->source);
    }

    public function test_no_rules_pays_regular(): void
    {
        $resolved = $this->price(PricingRows::product('5000.00'), $this->default);

        $this->assertPrice('5000.00', null, $resolved);
        $this->assertSame('5000.00', $resolved->regularPrice);
        $this->assertSame([], $resolved->candidates);
        $this->assertFalse($resolved->allVariationsRule);
        $this->assertFalse($resolved->unpriced);
        $this->assertNull($resolved->ruleId());
    }

    public function test_special_3000_beats_discount_4500(): void
    {
        $product = PricingRows::product('5000.00');
        $special = $this->special($product, 'fixed', '3000');
        $this->discount($product, 'fixed', '4500', $this->reseller);

        $resolved = $this->price($product, $this->reseller);

        $this->assertPrice('3000.00', ResolvedPrice::SPECIAL, $resolved);
        $this->assertSame($special->id, $resolved->special->id);
        $this->assertSame($special->id, $resolved->ruleId());
        $this->assertNull($resolved->discount);
        $this->assertTrue($resolved->allVariationsRule);
    }

    public function test_special_4800_against_reseller_4500(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '4800');
        $this->discount($product, 'fixed', '4500', $this->reseller);

        $this->assertPrice('4800.00', 'special', $this->price($product, $this->default));
        $this->assertPrice('4500.00', 'discount', $this->price($product, $this->reseller));
    }

    public function test_percent_comes_off_the_variation_price_and_fixed_keeps_its_gap(): void
    {
        $product = PricingRows::product('5000.00');
        $dearer = PricingRows::variation($product, '6000.00', sku: 'DEMO-001-BLUE');
        $dearest = PricingRows::variation($product, '7000.00', sku: 'DEMO-001-GREEN');
        $this->special($product, 'percent', '20');

        $this->assertPrice('4800.00', 'special', $this->price($product, null, 1, $dearer));

        $fixed = PricingRows::product('5000.00', 'DEMO-002');
        $gap = PricingRows::variation($fixed, '7000.00', sku: 'DEMO-002-RED');
        $this->special($fixed, 'fixed', '3000');

        $this->assertPrice('5000.00', 'special', $this->price($fixed, null, 1, $gap));
        $this->assertPrice('5600.00', 'special', $this->price($product, null, 1, $dearest));
    }

    public function test_overlapping_specials_lowest_wins(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '4000');
        $percent = $this->special($product, 'percent', '40');
        $this->special($product, 'fixed', '3500');

        $resolved = $this->price($product);

        $this->assertPrice('3000.00', 'special', $resolved);
        $this->assertSame($percent->id, $resolved->special->id);
        $this->assertSame(['4000.00', '3000.00', '3500.00'], collect($resolved->candidates)->pluck('price')->all());
    }

    public function test_expired_and_future_specials_are_ignored(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '1000', null, '2026-11-13', '2026-11-22');
        $this->special($product, 'fixed', '2000', null, '2026-11-24', '2026-11-28');

        $resolved = $this->price($product);

        $this->assertPrice('5000.00', null, $resolved);
        $this->assertSame(
            [PriceCandidate::NOT_RUNNING, PriceCandidate::NOT_RUNNING],
            collect($resolved->candidates)->pluck('reason')->all(),
        );
    }

    public function test_a_discount_applies_from_its_minimum_quantity(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'percent', '15', $this->reseller, 10);

        $this->assertSame('4500.00', $this->price($product, $this->reseller, 1)->price);
        $this->assertSame('4500.00', $this->price($product, $this->reseller, 9)->price);
        $this->assertSame('4250.00', $this->price($product, $this->reseller, 10)->price);
        $this->assertSame('5000.00', $this->price($product, $this->default, 10)->price);
    }

    public function test_buying_more_never_costs_more_per_item(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'fixed', '4700', null, 5);

        $this->assertSame('4500.00', $this->price($product, $this->reseller, 1)->price);
        $this->assertSame('4500.00', $this->price($product, $this->reseller, 5)->price);
    }

    public function test_a_tie_goes_to_the_special(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '4500');
        $this->discount($product, 'fixed', '4500', $this->reseller);

        $this->assertPrice('4500.00', 'special', $this->price($product, $this->reseller));
    }

    public function test_never_below_zero(): void
    {
        $product = PricingRows::product('5000.00');
        $small = PricingRows::variation($product, '4000.00');
        $this->special($product, 'fixed', '500');

        $resolved = $this->price($product, null, 1, $small);

        $this->assertPrice('0.00', 'special', $resolved);
        $this->assertSame('4000.00', $resolved->regularPrice);
    }

    public function test_a_rule_not_below_regular_is_ignored(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '5000');
        $this->discount($product, 'fixed', '6000', $this->reseller);

        $resolved = $this->price($product, $this->reseller);

        $this->assertPrice('5000.00', null, $resolved);
        $this->assertNull($resolved->special);
        $this->assertNull($resolved->discount);
        $this->assertSame(
            [['special', '5000.00', PriceCandidate::NOT_BELOW_REGULAR], ['discount', '6000.00', PriceCandidate::NOT_BELOW_REGULAR]],
            collect($resolved->candidates)->map(fn (PriceCandidate $c) => [$c->kind, $c->price, $c->reason])->all(),
        );
    }

    public function test_all_groups_against_group_discount_lowest_wins(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4700');
        $this->discount($product, 'fixed', '4500', $this->reseller);

        $this->assertPrice('4500.00', 'discount', $this->price($product, $this->reseller));
        $this->assertPrice('4700.00', 'discount', $this->price($product, $this->default));
        $this->assertPrice('4700.00', 'discount', $this->price($product));
    }

    public function test_a_null_group_gets_only_all_groups_discounts(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4700');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'fixed', '4400', $this->default);

        $resolved = $this->price($product);

        $this->assertPrice('4700.00', 'discount', $resolved);
        $this->assertSame(
            [null, PriceCandidate::OTHER_GROUP, PriceCandidate::OTHER_GROUP],
            collect($resolved->candidates)->pluck('reason')->all(),
        );
    }

    public function test_an_unknown_group_id_prices_as_null(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4700');
        $this->discount($product, 'fixed', '4500', $this->reseller);

        $unknown = $this->price($product, 999999);
        $none = $this->price($product);

        $this->assertPrice('4700.00', 'discount', $unknown);
        $this->assertSame($none->discount->id, $unknown->discount->id);
    }

    public function test_quantity_below_one_and_a_foreign_variation_throw(): void
    {
        $product = PricingRows::product('5000.00');
        $other = PricingRows::product('5000.00', 'DEMO-002');
        $large = PricingRows::variation($other, '5000.00', sku: 'DEMO-002-LARGE');
        $resolver = app(PriceResolver::class);

        try {
            $resolver->resolve($this->productModel($product), null, null, 0, $this->pricedAt());
            $this->fail('A quantity of 0 was priced.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('The quantity must be at least 1.', $e->getMessage());
        }

        try {
            $resolver->resolve($this->productModel($product), $this->variationModel($large), null, 1, $this->pricedAt());
            $this->fail('A Variation of another product was priced.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('That Variation belongs to another product.', $e->getMessage());
        }
    }

    public function test_rows_are_read_when_the_relations_are_not_loaded(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '3000');
        $bare = $this->productModel($product);

        $resolved = app(PriceResolver::class)->resolve($bare, null, null, 1, $this->pricedAt());

        $this->assertPrice('3000.00', 'special', $resolved);
        $this->assertTrue($bare->relationLoaded('specials'));
        $this->assertTrue($bare->relationLoaded('discounts'));
    }

    public function test_loaded_rows_issue_no_query(): void
    {
        $product = PricingRows::product('5000.00');
        $small = PricingRows::variation($product, '4000.00', sku: 'DEMO-001-S');
        $large = PricingRows::variation($product, '6000.00', sku: 'DEMO-001-L');
        $this->special($product, 'percent', '10');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'fixed', '3900', $this->reseller, 1, $small);
        $model = $this->productModel($product)->load(['specials', 'discounts']);
        $rows = [null, $this->variationModel($small), $this->variationModel($large)];
        $resolver = app(PriceResolver::class);
        $at = $this->pricedAt();

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        for ($i = 0; $i < 20; $i++) {
            $resolver->resolve($model, $rows[$i % 3], $i % 2 ? $this->reseller : null, 1 + $i, $at);
        }

        $this->assertSame(0, $queries);
    }

    public function test_tiers_list_the_steps_that_lower_the_price(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'fixed', '4500', null, 5);
        $this->discount($product, 'percent', '15', $this->reseller, 10);
        $this->discount($product, 'fixed', '1000', $this->default, 20);
        $resolver = app(PriceResolver::class);
        $model = $this->productModel($product);

        $this->assertSame([['quantity' => 10, 'price' => '4250.00']], $resolver->tiers($model, null, $this->reseller, $this->pricedAt()));
        $this->assertSame(
            [['quantity' => 5, 'price' => '4500.00'], ['quantity' => 20, 'price' => '1000.00']],
            $resolver->tiers($model, null, $this->default, $this->pricedAt()),
        );
    }

    public function test_tiers_are_hidden_by_a_special_that_beats_them(): void
    {
        $product = PricingRows::product('5000.00');
        $this->special($product, 'fixed', '3000');
        $this->discount($product, 'fixed', '4500', null, 5);

        $this->assertSame([], app(PriceResolver::class)->tiers($this->productModel($product), null, $this->default, $this->pricedAt()));
    }

    public function test_tier_quantities_list_every_quantity_for_the_group_unpruned(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4500', $this->reseller);
        $this->discount($product, 'fixed', '4500', null, 5);
        $this->discount($product, 'percent', '15', $this->reseller, 10);
        $this->discount($product, 'fixed', '4900', $this->reseller, 10);
        $this->discount($product, 'fixed', '1000', $this->default, 20);
        $resolver = app(PriceResolver::class);
        $model = $this->productModel($product);

        $this->assertSame([5, 10], $resolver->tierQuantities($model, null, $this->reseller));
        $this->assertSame([5, 20], $resolver->tierQuantities($model, null, $this->default));
        $this->assertSame([5], $resolver->tierQuantities($model, null, null));
    }

    public function test_on_sale_reads_running_specials_below_regular_only(): void
    {
        $product = PricingRows::product('5000.00');
        $this->discount($product, 'fixed', '4000');
        $resolver = app(PriceResolver::class);

        $this->assertFalse($resolver->onSale($this->productModel($product), null, $this->pricedAt()));

        $this->special($product, 'fixed', '4500', group: $this->reseller);

        $this->assertFalse($resolver->onSale($this->productModel($product), null, $this->pricedAt()));
        $this->assertTrue($resolver->onSale($this->productModel($product), $this->reseller, $this->pricedAt()));
    }
}
