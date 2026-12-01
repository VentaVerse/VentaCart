<?php

namespace Tests\Feature\Customers;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductSpecial;
use App\Support\Customers\CustomerGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A special for one customer group blocks deleting that group: a deleted group would leave the
 * special for nobody, and the group's buyers would silently pay more.
 */
class SpecialGroupUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_group_special_blocks_the_delete_and_is_counted(): void
    {
        $resellers = CustomerGroup::create(['name' => 'Resellers']);
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true]);
        ProductSpecial::create(['product_id' => $product->id, 'customer_group_id' => $resellers->id, 'price_type' => 'fixed', 'value' => 80, 'ends_at' => now()->addWeek()]);

        try {
            app(CustomerGroups::class)->delete($resellers);
            $this->fail('The group was deleted.');
        } catch (ValidationException $e) {
            $this->assertSame('Resellers is used by 1 special.', $e->errors()['group'][0]);
        }

        $this->assertNotNull(CustomerGroup::find($resellers->id));
        $this->assertSame(1, $resellers->specials()->count());
    }
}
