<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\Events\PriceRulesChanged;
use App\Support\Pricing\PriceListScope;
use App\Support\Pricing\PriceModels;
use App\Support\Pricing\PricingWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Pricing\Fixtures\BuildsPricingAccess;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\Feature\Pricing\Fixtures\PricingUser;
use Tests\TestCase;

/** The one writer of specials and discounts: whole lists, in scope, checked first. */
class PricingWriterTest extends TestCase
{
    use BuildsPricingAccess;
    use PricedRules;
    use RefreshDatabase;

    private int $product;

    private int $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
        config(['pricing.special_end_required' => false]);
        $this->product = PricingRows::product('1000.00');
        $this->group = PricingRows::group('Reseller');
    }

    private function writer(): PricingWriter
    {
        return app(PricingWriter::class);
    }

    private function errors(callable $write): array
    {
        try {
            $write();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        $this->fail('The writer did not refuse.');
    }

    private function discountRow(array $row = []): array
    {
        return $row + ['customer_group_id' => null, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => '900'];
    }

    private function specialRow(array $row = []): array
    {
        return $row + ['customer_group_id' => null, 'price_type' => 'fixed', 'value' => '800', 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-31'];
    }

    private function rows(string $kind): array
    {
        return PriceModels::rule($kind)::where('product_id', $this->product)->orderBy('id')->get()->all();
    }

    public function test_a_list_replaces_the_stored_rows_and_names_who_wrote_it(): void
    {
        Event::fake([PriceRulesChanged::class]);
        $user = PricingUser::make();
        $this->discount($this->product, 'fixed', '950');

        $change = $this->writer()->replaceDiscounts($this->productModel($this->product), [
            $this->discountRow(),
            $this->discountRow(['customer_group_id' => $this->group, 'min_quantity' => 5, 'price_type' => 'percent', 'value' => '12.5']),
        ], PriceListScope::product(), $user);

        $this->assertTrue($change->changed);
        $this->assertCount(1, $change->before);
        $this->assertCount(2, $change->after);
        $rows = $this->rows('discounts');
        $this->assertSame(['900.0000', '12.5000'], array_map(fn ($row) => $row->value, $rows));
        $this->assertSame('Juan Dela Cruz', $rows[0]->created_by_name);
        $this->assertSame($user->getAuthIdentifier(), $rows[0]->created_by);
        Event::assertDispatched(PriceRulesChanged::class, fn (PriceRulesChanged $e) => $e->productId === $this->product && $e->kind === 'discounts');
    }

    public function test_an_unchanged_list_writes_nothing(): void
    {
        $this->writer()->replaceSpecials($this->productModel($this->product), [$this->specialRow()], PriceListScope::product());
        $id = $this->rows('specials')[0]->id;
        Event::fake([PriceRulesChanged::class]);

        $change = $this->writer()->replaceSpecials($this->productModel($this->product), [$this->specialRow(['value' => '800.00'])], PriceListScope::product());

        $this->assertFalse($change->changed);
        $this->assertSame($id, $this->rows('specials')[0]->id);
        Event::assertNotDispatched(PriceRulesChanged::class);
    }

    public function test_a_scope_touches_only_its_own_rows(): void
    {
        $red = PricingRows::variation($this->product, '1000.00');
        $this->discount($this->product, 'fixed', '700', null, 1, $red);
        $this->discount($this->product, 'fixed', '950');

        $this->writer()->replaceDiscounts($this->productModel($this->product), [$this->discountRow(['value' => '920'])], PriceListScope::allVariations());

        $this->assertSame(['700.0000', '920.0000'], array_map(fn ($row) => $row->value, $this->rows('discounts')));

        $this->writer()->replaceDiscounts($this->productModel($this->product), [$this->discountRow(['value' => '650'])], PriceListScope::variation($red));

        $rows = $this->rows('discounts');
        $this->assertSame(['920.0000', '650.0000'], array_map(fn ($row) => $row->value, $rows));
        $this->assertSame($red, $rows[1]->variation_id);

        $errors = $this->errors(fn () => $this->writer()->replaceDiscounts($this->productModel($this->product), [$this->discountRow(['variation_id' => $red])], PriceListScope::allVariations()));
        $this->assertSame(['This list holds rows for all Variations only.'], $errors['discounts.0.variation_id']);
    }

    public function test_rows_the_database_cannot_place_are_refused(): void
    {
        $other = PricingRows::variation(PricingRows::product('500.00', 'DEMO-002'), '500.00', sku: 'DEMO-002-RED');
        $model = $this->productModel($this->product);

        $errors = $this->errors(fn () => $this->writer()->replaceDiscounts($model, [
            $this->discountRow(['customer_group_id' => 999999]),
            $this->discountRow(['variation_id' => $other]),
            $this->discountRow(['min_quantity' => 3]),
            $this->discountRow(['min_quantity' => 3, 'value' => '880']),
        ], PriceListScope::product()));

        $this->assertSame(['That customer group does not exist.'], $errors['discounts.0.customer_group_id']);
        $this->assertSame(["That Variation is not one of this product's Variations."], $errors['discounts.1.variation_id']);
        $this->assertSame(['Another row already has this Variation, group and minimum quantity.'], $errors['discounts.3.min_quantity']);
        $this->assertSame([], $this->rows('discounts'));
    }

    public function test_overlapping_specials_are_refused_unless_allowed(): void
    {
        $model = $this->productModel($this->product);
        $rows = [$this->specialRow(), $this->specialRow(['value' => '750', 'starts_at' => '2026-12-15'])];

        $errors = $this->errors(fn () => $this->writer()->replaceSpecials($model, $rows, PriceListScope::product()));
        $this->assertArrayHasKey('specials.1.starts_at', $errors);

        $this->writer()->allowingOverlaps()->replaceSpecials($model, $rows, PriceListScope::product());
        $this->assertCount(2, $this->rows('specials'));
    }

    public function test_a_list_longer_than_the_limit_is_refused(): void
    {
        config(['pricing.max_rules_per_list' => 2]);

        $errors = $this->errors(fn () => $this->writer()->replaceDiscounts($this->productModel($this->product), [
            $this->discountRow(['min_quantity' => 1]), $this->discountRow(['min_quantity' => 2]), $this->discountRow(['min_quantity' => 3]),
        ], PriceListScope::product()));

        $this->assertSame(['At most 2 rows per list.'], $errors['discounts']);
    }

    public function test_a_row_not_below_the_regular_price_is_saved_with_a_warning(): void
    {
        $change = $this->writer()->replaceDiscounts($this->productModel($this->product), [$this->discountRow(['value' => '1000'])], PriceListScope::product());

        $this->assertSame(['discounts.0' => '1000.00 is not below the regular price 1000.00, so it never applies.'], $change->warnings);
        $this->assertCount(1, $this->rows('discounts'));
    }

    public function test_the_user_needs_the_right_to_write_the_product(): void
    {
        $viewer = $this->pricingUser([]);
        $errors = $this->errors(fn () => $this->writer()->replaceDiscounts($this->productModel($this->product), [$this->discountRow()], PriceListScope::product(), $viewer));
        $this->assertSame([PricingWriter::REFUSED], $errors['discounts']);

        // Reading the product is not enough, on a stored product or one made in the same save.
        $reader = $this->pricingUser(['products.view']);
        $fresh = $this->productModel($this->product);
        $fresh->wasRecentlyCreated = true;
        $errors = $this->errors(fn () => $this->writer()->replaceDiscounts($fresh, [$this->discountRow()], PriceListScope::product(), $reader));
        $this->assertSame([PricingWriter::REFUSED], $errors['discounts']);

        $this->writer()->replaceDiscounts($fresh, [$this->discountRow()], PriceListScope::product(), $this->pricingUser(['products.edit']));
        $this->assertCount(1, $this->rows('discounts'));

        $this->writer()->replaceDiscounts($this->productModel($this->product), [], PriceListScope::product(), $this->pricingUser(['products.edit']));
        $this->assertSame([], $this->rows('discounts'));
    }
}
