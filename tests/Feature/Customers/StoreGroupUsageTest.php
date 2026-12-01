<?php

namespace Tests\Feature\Customers;

use App\Models\CustomerGroup;
use App\Support\Customers\CustomerGroups;
use App\Support\Customers\CustomerGroupUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/**
 * Everything in the store that names a customer group blocks deleting it: an empty group on a
 * coupon, a rate or a rule means every customer, so a deleted group would widen it.
 */
class StoreGroupUsageTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $resellers;

    protected function setUp(): void
    {
        parent::setUp();

        // Made by its extension when it is installed.
        if (! Schema::hasTable('abandoned_cart_rules')) {
            (require base_path('extensions/abandoned-carts/database/migrations/2026_03_27_100001_create_abandoned_cart_rules_table.php'))->up();
        }

        $this->resellers = CustomerGroup::create(['name' => 'Resellers']);
    }

    private function refusal(): ?string
    {
        try {
            app(CustomerGroups::class)->delete($this->resellers);
        } catch (ValidationException $e) {
            return $e->errors()['group'][0];
        }

        return null;
    }

    /** @return array<string, array{0: string, 1: \Closure}> kind => [message, make one use of the group] */
    public static function uses(): array
    {
        return [
            'discounts' => ['Resellers is used by 1 discount.', fn (int $id) => CustomerRows::discount($id)],
            'specials' => ['Resellers is used by 1 special.', fn (int $id) => DB::table('product_specials')->insert([
                'product_id' => DB::table('products')->insertGetId(['store_id' => 1, 'name' => 'Demo Special', 'slug' => 'demo-special', 'price' => 100, 'created_at' => now(), 'updated_at' => now()]),
                'customer_group_id' => $id, 'price_type' => 'fixed', 'value' => 80, 'ends_at' => '2099-12-31 23:59:59',
            ])],
            'visibility' => ['Resellers is used by 1 product limited to it.', fn (int $id) => CustomerRows::visibility($id)],
            'customers' => ['Resellers is used by 1 customer.', fn (int $id) => CustomerRows::customer(['customer_group_id' => $id])],
            'orders' => ['Resellers is used by 1 order.', fn (int $id) => CustomerRows::order(CustomerRows::customer(), $id, '100.00', '2026-03-01 10:00:00')],
            'coupons' => ['Resellers is used by 1 coupon.', fn (int $id) => DB::table('coupons')->insert([
                'code' => 'DEMO10', 'name' => 'Demo', 'type' => 'percent', 'discount_value' => 10, 'free_shipping' => false,
                'customer_eligibility' => 'all', 'customer_group_id' => $id, 'is_active' => true,
            ])],
            'flat_shipping_rates' => ['Resellers is used by 1 flat shipping rate.', fn (int $id) => DB::table('flat_shipping_rates')->insert([
                'name' => 'Metro', 'customer_group_id' => $id, 'cost' => 100, 'is_active' => true, 'sort_order' => 0,
            ])],
            'weight_based_shipping' => ['Resellers is used by 1 weight-based shipping method.', fn (int $id) => DB::table('weight_based_method_customer_group')->insert([
                'weight_based_method_id' => DB::table('weight_based_methods')->insertGetId(self::weightMethod()), 'customer_group_id' => $id,
            ])],
            'abandoned_cart_rules' => ['Resellers is used by 1 abandoned cart rule.', fn (int $id) => DB::table('abandoned_cart_rules')->insert([
                'store_id' => DB::table('stores')->orderBy('id')->value('id'),
                'email_template_id' => DB::table('email_templates')->insertGetId(['slug' => 'demo-reminder', 'name' => 'Demo reminder', 'subject' => 'Your cart', 'body' => 'Come back']),
                'customer_group_id' => $id,
            ])],
            'free_shipping_include' => ['Resellers is used by 1 free shipping rule.', fn (int $id) => DB::table('free_shipping_rules')->insert([
                'name' => 'Free', 'customer_group_ids' => json_encode([(string) $id]), 'apply_whole_cart' => false, 'show_badge' => false, 'sort_order' => 0, 'is_active' => true,
            ])],
            'free_shipping_exclude' => ['Resellers is used by 1 free shipping rule.', fn (int $id) => DB::table('free_shipping_rules')->insert([
                'name' => 'Free', 'exclude_customer_group_ids' => json_encode([$id]), 'apply_whole_cart' => false, 'show_badge' => false, 'sort_order' => 0, 'is_active' => true,
            ])],
            'payment_include' => ['Resellers is used by 1 payment method restriction.', fn (int $id) => DB::table('payment_method_restrictions')->insert([
                'payment_method' => 'cod', 'customer_group_ids' => json_encode([$id]), 'is_active' => true,
            ])],
            'payment_exclude' => ['Resellers is used by 1 payment method restriction.', fn (int $id) => DB::table('payment_method_restrictions')->insert([
                'payment_method' => 'cod', 'exclude_customer_group_ids' => json_encode([(string) $id]), 'is_active' => true,
            ])],
            'review_requests' => ['Resellers is used by 1 review request setting.', fn (int $id) => DB::table('settings')->insert([
                'group' => 'reviews', 'key' => 'review_customer_groups', 'value' => json_encode([(string) $id]),
            ])],
        ];
    }

    #[DataProvider('uses')]
    public function test_each_use_blocks_the_delete(string $message, \Closure $use): void
    {
        $use($this->resellers->id);

        $this->assertSame($message, $this->refusal());
        $this->assertTrue(CustomerGroup::whereKey($this->resellers->id)->exists());
    }

    public function test_an_unused_group_is_deleted_and_another_settings_list_is_not_a_use(): void
    {
        DB::table('settings')->insert(['group' => 'reviews', 'key' => 'other_list', 'value' => json_encode([(string) $this->resellers->id])]);

        $this->assertNull($this->refusal());
        $this->assertFalse(CustomerGroup::whereKey($this->resellers->id)->exists());
    }

    public function test_the_store_registers_every_kind(): void
    {
        $this->assertSame([
            'discounts', 'specials', 'visibility', 'customers', 'orders', 'coupons', 'flat_shipping_rates', 'weight_based_shipping',
            'abandoned_cart_rules', 'free_shipping_rules', 'payment_restrictions', 'review_requests',
        ], array_keys(app(CustomerGroupUsage::class)->kinds()));
    }

    private static function weightMethod(): array
    {
        $row = [];
        foreach (Schema::getColumns('weight_based_methods') as $column) {
            if ($column['nullable'] || $column['default'] !== null || $column['auto_increment']) {
                continue;
            }
            $row[$column['name']] = str_contains($column['type'], 'char') || str_contains($column['type'], 'text') ? 'Demo' : 0;
        }

        return $row;
    }
}
