<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PricingRules;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The limits every pricing writer and validator shares. */
class PricingRulesTest extends TestCase
{
    private function errors(string $kind, array $rows): array
    {
        try {
            app(PricingRules::class)->validate($kind, $rows);
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    private function special(array $row = []): array
    {
        return $row + ['price_type' => 'fixed', 'value' => '800', 'starts_at' => null, 'ends_at' => '2026-12-31'];
    }

    public function test_a_plain_value_passes_and_anything_else_is_refused(): void
    {
        config(['pricing.special_end_required' => true]);

        $this->assertSame([], $this->errors('specials', [$this->special(), $this->special(['value' => '12.3456', 'starts_at' => '2027-01-01', 'ends_at' => '2027-01-31'])]));

        foreach (['1,200', '1e3', '-5', '12.34567', ' 9', '123456789012'] as $value) {
            $this->assertArrayHasKey('specials.0.value', $this->errors('specials', [$this->special(['value' => $value])]), $value);
        }
        $this->assertArrayHasKey('specials.0.value', $this->errors('specials', [$this->special(['value' => 12.5])]));
    }

    public function test_a_percent_is_above_0_and_below_100(): void
    {
        foreach (['0', '100', '150'] as $value) {
            $this->assertSame(
                ['A percent must be above 0 and below 100.'],
                $this->errors('discounts', [['price_type' => 'percent', 'value' => $value]])['discounts.0.value'] ?? null,
                $value,
            );
        }
        $this->assertSame([], $this->errors('discounts', [['price_type' => 'percent', 'value' => '99.9999']]));
    }

    public function test_a_fixed_zero_follows_the_zero_price_setting(): void
    {
        config(['pricing.allow_zero_price' => true]);
        $this->assertSame([], $this->errors('discounts', [['price_type' => 'fixed', 'value' => '0']]));

        config(['pricing.allow_zero_price' => false]);
        $this->assertSame(['A fixed value must be above 0.'], $this->errors('discounts', [['price_type' => 'fixed', 'value' => '0']])['discounts.0.value']);
    }

    public function test_the_end_follows_the_setting_and_the_start(): void
    {
        config(['pricing.special_end_required' => true]);
        $this->assertSame(['An end date is required.'], $this->errors('specials', [$this->special(['ends_at' => null])])['specials.0.ends_at']);

        config(['pricing.special_end_required' => false]);
        $this->assertSame([], $this->errors('specials', [$this->special(['ends_at' => null])]));

        $this->assertSame(
            ['The end must be on or after the start.'],
            $this->errors('specials', [$this->special(['starts_at' => '2026-12-31 18:00', 'ends_at' => '2026-12-31 09:00'])])['specials.0.ends_at'],
        );
        $this->assertSame(['The start is not a date.'], $this->errors('specials', [$this->special(['starts_at' => '2026-02-31'])])['specials.0.starts_at']);
    }

    public function test_overlapping_specials_share_a_variation_and_a_group(): void
    {
        $rules = app(PricingRules::class);
        $rows = [
            ['variation_id' => null, 'customer_group_id' => null, 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-10'],
            // Shares the last day: both ends are inclusive.
            ['variation_id' => null, 'customer_group_id' => null, 'starts_at' => '2026-12-10', 'ends_at' => '2026-12-20'],
            // Another group, the same window: a key of its own.
            ['variation_id' => null, 'customer_group_id' => 7, 'starts_at' => '2026-12-01', 'ends_at' => '2026-12-10'],
            // One Variation, open at the start: overlaps nothing of its own key.
            ['variation_id' => 3, 'customer_group_id' => null, 'starts_at' => null, 'ends_at' => '2026-12-31'],
            ['variation_id' => null, 'customer_group_id' => null, 'starts_at' => '2026-12-21', 'ends_at' => null],
        ];

        $this->assertSame(['specials.1.starts_at'], array_keys($rules->specialOverlaps($rows)));
        $this->assertArrayHasKey('specials.1.starts_at', $this->errors('specials', array_map(fn ($row) => $row + ['price_type' => 'fixed', 'value' => '1'], $rows)));
    }

    public function test_the_list_size_comes_from_the_config(): void
    {
        config(['pricing.max_rules_per_list' => 3]);

        $this->assertSame(3, app(PricingRules::class)->maxRulesPerList());
    }
}
