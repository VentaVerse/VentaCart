<?php

namespace Tests\Feature\Marketing;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\Coupons\Models\Coupon;
use Extensions\Coupons\Models\CouponRestriction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The coupon list, the coupon page and the coupon settings, drawn with the admin UI kit: the
 * list's search and filters, its rows, menu and pager, and its empty states; the record with Save
 * in the header and the save bar, the restriction pickers filled from the saved restrictions, and
 * Delete in the overflow menu; and the settings page's one sheet. The writes are the same as
 * before.
 */
class CouponAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('coupons');
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    /** The page header's own buttons, so the main menu's links do not count. */
    private function headerActions(string $html): string
    {
        $start = strpos($html, 'class="phead__acts"');
        $this->assertNotFalse($start, 'the page has a header with actions');

        return substr($html, $start, strpos($html, 'class="banners"', $start) - $start);
    }

    public function test_the_settings_page_holds_no_second_door_to_the_coupon_list(): void
    {
        // The coupon list has its own menu entry; the settings header does not link to it again.
        $html = $this->get(route('admin.coupons.settings'))->assertOk()->getContent();

        $this->assertStringNotContainsString('href="'.route('admin.coupons.index').'"', $this->headerActions($html));
    }

    private function coupon(string $code, array $extra = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => $code,
            'name' => 'Demo '.$code,
            'type' => 'percent',
            'discount_value' => 10,
            'customer_eligibility' => 'all',
            'is_active' => true,
        ], $extra));
    }

    public function test_the_list_is_a_kit_list_with_search_filters_and_a_row_menu(): void
    {
        $welcome = $this->coupon('WELCOME10');
        $this->coupon('SHIPFREE', ['type' => 'free_shipping', 'discount_value' => 0, 'is_active' => false]);

        $html = $this->get(route('admin.coupons.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Coupons</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">2 coupons.</p>', $html);
        $this->assertStringContainsString('href="'.route('admin.coupons.create').'" class="btn btn--primary"', $html);
        $this->assertStringContainsString('href="'.route('admin.coupons.settings').'"', $html);
        $this->assertStringContainsString('placeholder="Code or name"', $html);
        $this->assertStringContainsString('data-list-filter="type"', $html);
        $this->assertStringContainsString('data-list-filter="status"', $html);
        $this->assertStringContainsString('table--phone-cards', $html);

        preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $head);
        $this->assertSame(['Code', 'Type', 'Discount', 'Uses', 'Status', 'Runs'], array_values(array_filter(
            array_map(fn ($cell) => trim(strip_tags($cell)), explode('</th>', $head[1])),
            fn ($text) => $text !== '' && $text !== 'Actions',
        )));

        $this->assertMatchesRegularExpression('/<tr data-coupon="'.$welcome->id.'"[^>]*>/', $html);
        $this->assertStringContainsString('<span class="mono">10%</span>', $html);
        $this->assertStringContainsString('data-confirm="Delete WELCOME10?"', $html);
        $this->assertStringContainsString('action="'.route('admin.coupons.destroy', $welcome).'"', $html);
        $this->assertStringContainsString('class="pager"', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);
    }

    public function test_filters_narrow_the_list_and_offer_clear(): void
    {
        $this->coupon('WELCOME10');
        $this->coupon('SHIPFREE', ['type' => 'free_shipping', 'discount_value' => 0, 'is_active' => false]);

        $html = $this->get(route('admin.coupons.index', ['type' => 'free_shipping']))->assertOk()->getContent();
        $this->assertStringContainsString('SHIPFREE', $html);
        $this->assertStringNotContainsString('WELCOME10', $html);
        $this->assertStringContainsString('Clear filters', $html);
        $this->assertStringContainsString('<option value="free_shipping" selected>', $html);

        $html = $this->get(route('admin.coupons.index', ['status' => 'inactive', 'search' => 'ship']))->assertOk()->getContent();
        $this->assertStringContainsString('SHIPFREE', $html);
        $this->assertStringNotContainsString('WELCOME10', $html);

        // An unknown filter value is ignored rather than matching nothing.
        $html = $this->get(route('admin.coupons.index', ['type' => 'bogus']))->assertOk()->getContent();
        $this->assertStringContainsString('SHIPFREE', $html);
        $this->assertStringContainsString('WELCOME10', $html);

        $this->get(route('admin.coupons.index', ['search' => 'nothing-like-this']))
            ->assertOk()->assertSee('No coupons match');
    }

    public function test_the_rows_choice_is_honored_and_bounded(): void
    {
        foreach (range(1, 22) as $i) {
            $this->coupon('DEMO-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT));
        }

        $html = $this->get(route('admin.coupons.index', ['per' => 20]))->assertOk()->getContent();
        $this->assertSame(20, preg_match_all('/<tr data-coupon="/', $html));
        $this->assertStringContainsString('Page 1 of 2', $html);

        $html = $this->get(route('admin.coupons.index', ['per' => 7]))->assertOk()->getContent();
        $this->assertSame(22, preg_match_all('/<tr data-coupon="/', $html));
    }

    public function test_with_no_coupons_the_empty_state_holds_the_one_primary(): void
    {
        $html = $this->get(route('admin.coupons.index'))->assertOk()->getContent();

        $this->assertStringContainsString('No coupons yet', $html);
        $this->assertMatchesRegularExpression('/class="empty__act">\s*<a href="'.preg_quote(route('admin.coupons.create'), '/').'" class="btn btn--primary"/', $html);
        preg_match('/<div class="phead__acts">(.*?)<\/div>/s', $html, $acts);
        $this->assertStringNotContainsString('btn--primary', $acts[1] ?? '');
        $this->assertStringNotContainsString('type="search" name="search"', $html);
    }

    public function test_the_new_coupon_page_is_a_kit_record_with_cancel_in_the_save_bar(): void
    {
        $html = $this->get(route('admin.coupons.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New coupon</h1>', $html);
        $this->assertStringContainsString('id="coupon-form"', $html);
        $this->assertStringContainsString('data-save-mode="page"', $html);
        $this->assertStringContainsString('action="'.route('admin.coupons.store').'"', $html);
        $this->assertStringContainsString('Create coupon', $html);
        $this->assertStringContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('coupon-more', $html);
        foreach (['restriction_products', 'restriction_categorys', 'restriction_brands'] as $name) {
            $this->assertStringContainsString('name="'.$name.'" value="[]"', $html);
        }
        $this->assertStringNotContainsString('v-head', $html);
    }

    public function test_the_coupon_page_fills_the_pickers_from_the_saved_restrictions(): void
    {
        $coupon = $this->coupon('WELCOME10', ['times_used' => 3]);
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10]);
        $category = Category::create(['store_id' => 1, 'name' => 'Pedals', 'slug' => 'pedals']);
        $brand = Brand::create(['store_id' => 1, 'name' => 'Demo Brand', 'slug' => 'demo-brand']);
        foreach (['product' => $product->id, 'category' => $category->id, 'brand' => $brand->id] as $type => $id) {
            CouponRestriction::create(['coupon_id' => $coupon->id, 'restriction_type' => $type, 'restriction_id' => $id]);
        }

        $html = $this->get(route('admin.coupons.edit', $coupon))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">WELCOME10</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">Used 3 times.</p>', $html);
        $this->assertStringContainsString('action="'.route('admin.coupons.update', $coupon).'"', $html);
        $this->assertStringContainsString('name="restriction_products" value="['.$product->id.']"', $html);
        $this->assertStringContainsString('name="restriction_categorys" value="['.$category->id.']"', $html);
        $this->assertStringContainsString('name="restriction_brands" value="['.$brand->id.']"', $html);
        $this->assertStringContainsString('Demo Pedal (DEMO-001)', $html);
        $this->assertStringContainsString('data-discard', $html);
        // Delete sits in the header's overflow menu, behind the kit's confirm.
        $this->assertMatchesRegularExpression('/id="coupon-more".*?action="'.preg_quote(route('admin.coupons.destroy', $coupon), '/').'".*?data-confirm="Delete WELCOME10\?"/s', $html);
    }

    public function test_a_refused_save_comes_back_dirty_with_the_banner(): void
    {
        $this->from(route('admin.coupons.create'))
            ->post(route('admin.coupons.store'), ['code' => 'bad code!', 'name' => '', 'type' => 'percent', 'customer_eligibility' => 'all'])
            ->assertRedirect(route('admin.coupons.create'));

        $html = $this->get(route('admin.coupons.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertStringContainsString('Code may only contain letters, numbers, and hyphens.', $html);
        $this->assertSame(0, Coupon::count());
    }

    public function test_the_settings_page_is_a_kit_page_with_its_sheet(): void
    {
        $html = $this->get(route('admin.coupons.settings'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Coupon settings</h1>', $html);
        $this->assertStringContainsString('id="coupon-settings-form"', $html);
        $this->assertStringContainsString('name="settings[coupon_sort_order]"', $html);
        $this->assertStringContainsString('value="400"', $html);
        $this->assertStringContainsString('href="'.route('admin.coupons.index').'"', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $this->post(route('admin.settings.update'), [
            'group' => 'totals',
            '_redirect' => route('admin.coupons.settings'),
            'settings' => ['coupon_sort_order' => '350'],
        ])->assertRedirect(route('admin.coupons.settings'));
        $this->assertStringContainsString('value="350"', $this->get(route('admin.coupons.settings'))->getContent());
    }
}
