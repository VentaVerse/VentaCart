<?php

namespace Tests\Feature\Costs;

use App\Support\Costs\CostFields;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Tests\TestCase;

/** The cost inputs' rules, how a typed or stored value reads, and how an input shows it. */
class CostFieldsTest extends TestCase
{
    private function fails(array $data, string $prefix = ''): array
    {
        return Validator::make($data, CostFields::rules($prefix), CostFields::messages($prefix))->errors()->toArray();
    }

    public function test_the_product_rules_cover_three_inputs_and_a_variation_two(): void
    {
        $this->assertSame(CostFields::INPUTS, array_keys(CostFields::rules()));
        $this->assertSame(['variants.*.cost_amount', 'variants.*.cost_additional'], array_keys(CostFields::rules('variants.*.')));
    }

    public function test_plain_amounts_pass_and_blank_passes(): void
    {
        $this->assertSame([], $this->fails(['cost_amount' => '600', 'cost_percentage' => '5.25', 'cost_additional' => '12.3456']));
        $this->assertSame([], $this->fails(['cost_amount' => '', 'cost_percentage' => null, 'cost_additional' => '0']));
        $this->assertSame([], $this->fails(['cost_amount' => CostFields::MAX_AMOUNT, 'cost_percentage' => '100']));
    }

    public function test_a_negative_an_overflow_and_too_many_places_are_refused(): void
    {
        $errors = $this->fails(['cost_amount' => '-1', 'cost_percentage' => '101', 'cost_additional' => '1.23456']);

        $this->assertSame(['cost_amount', 'cost_percentage', 'cost_additional'], array_keys($errors));
        $this->assertContains('Cost % cannot be above 100.', $errors['cost_percentage']);
        $this->assertContains('Additional cost takes at most 4 decimal places.', $errors['cost_additional']);
        $this->assertArrayHasKey('cost_percentage', $this->fails(['cost_percentage' => '5.125']));
        $this->assertArrayHasKey('cost_amount', $this->fails(['cost_amount' => '100000000000']));
    }

    public function test_text_a_locale_might_type_is_refused(): void
    {
        foreach (['1,200', '1e3', 'abc', '+5', ' 5 x'] as $typed) {
            $this->assertArrayHasKey('cost_amount', $this->fails(['cost_amount' => $typed]), $typed);
        }
    }

    public function test_a_variation_row_is_checked_on_its_own_key(): void
    {
        $errors = $this->fails(['variants' => [['cost_amount' => '5'], ['cost_additional' => '-2']]], 'variants.*.');

        $this->assertSame(['variants.1.cost_additional'], array_keys($errors));
    }

    public function test_blank_and_zero_are_stored_as_no_cost(): void
    {
        foreach ([null, '', '0', '0.00', 0, 0.0, '000'] as $value) {
            $this->assertNull(CostFields::stored($value), var_export($value, true));
        }

        $this->assertSame('600.0000', CostFields::stored('600'));
        $this->assertSame('12.3450', CostFields::stored('12.345'));
        $this->assertSame('600.5000', CostFields::stored(600.5));
        $this->assertSame('7.0000', CostFields::stored(7));
    }

    public function test_a_negative_or_unplain_value_cannot_be_stored(): void
    {
        foreach (['-1', '1,2', 'abc'] as $value) {
            try {
                CostFields::stored($value);
                $this->fail("Stored {$value}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_an_input_shows_a_stored_amount_without_trailing_zeros_past_two_places(): void
    {
        $this->assertSame('600.00', CostFields::decimal('600.0000'));
        $this->assertSame('12.345', CostFields::decimal('12.3450'));
        $this->assertSame('5.25', CostFields::decimal('5.25'));
        $this->assertSame('600', CostFields::decimal('600'));
        $this->assertNull(CostFields::decimal(null));
        $this->assertNull(CostFields::decimal(''));
    }

    public function test_each_input_has_a_label_and_help(): void
    {
        $this->assertSame(['Cost', 'Cost %', 'Additional cost'], array_column(CostFields::FIELDS, 'label'));
        $this->assertSame(CostFields::INPUTS, array_keys(CostFields::FIELDS));
    }
}
