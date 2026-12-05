<?php

namespace Tests\Feature\Catalog;

use App\Models\Attribute;
use App\Models\AttributeGroup;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The attribute list and the attribute page, drawn with the admin UI kit: the header with
 * New attribute, the search, the table with a heading row per group and each attribute's
 * menu, the pager and the empty states; then the record with its Details and Where it shows,
 * and Save in the header.
 */
class AttributeListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function attribute(string $name, string $group = 'Details', array $extra = []): Attribute
    {
        $groupModel = AttributeGroup::firstOrCreate(['name' => $group]);

        return Attribute::create(['attribute_group_id' => $groupModel->id, 'name' => $name] + $extra);
    }

    public function test_the_header_offers_new_attribute_and_the_tool_row_searches(): void
    {
        $this->attribute('Origin');

        $html = $this->get(route('admin.attributes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Attributes</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 attribute.</p>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.attributes.create'), '/') . '" class="btn btn--primary">.*?New attribute\s*<\/a>/s',
            $html,
        );
        $this->assertStringContainsString('<input class="input" type="search" name="search" value="" placeholder="Attribute or group name"', $html);
        $this->assertStringNotContainsString('Clear search', $html);
        // No bulk actions, so no checkboxes.
        $this->assertStringNotContainsString('data-bulk-scope', $html);
        $this->assertStringNotContainsString('data-row-check', $html);
    }

    public function test_rows_sit_under_their_group_in_order_with_flags_and_product_counts(): void
    {
        $origin = $this->attribute('Origin', 'Farm', ['sort_order' => 1, 'is_filterable' => true, 'show_on_card' => true]);
        $altitude = $this->attribute('Altitude', 'Farm', ['sort_order' => 0]);
        $weight = $this->attribute('Weight', 'Pack');
        AttributeGroup::where('name', 'Pack')->update(['sort_order' => 5]);
        foreach (['DEMO-001', 'DEMO-002'] as $n => $sku) {
            $product = Product::create(['store_id' => 1, 'name' => "Demo Coffee {$n}", 'slug' => "demo-coffee-{$n}", 'sku' => $sku, 'price' => 10]);
            $product->productAttributes()->create(['attribute_id' => $origin->id, 'value' => 'Sagada']);
        }

        $html = $this->get(route('admin.attributes.index'))->assertOk()->getContent();

        preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $head);
        $this->assertSame(['Attribute', 'Filterable', 'On cards', 'Products'], array_values(array_filter(
            array_map(fn ($cell) => trim(strip_tags($cell)), explode('</th>', $head[1])),
            fn ($text) => $text !== '' && $text !== 'Actions',
        )));

        $farm = AttributeGroup::where('name', 'Farm')->value('id');
        $pack = AttributeGroup::where('name', 'Pack')->value('id');
        preg_match_all('/<tr (?:class="group-row" data-group="(\d+)"|data-attribute="(\d+)")/', $html, $rows, PREG_SET_ORDER);
        $order = array_map(fn ($m) => ($m[1] ?? '') !== '' ? 'g' . $m[1] : 'a' . $m[2], $rows);
        $this->assertSame(["g{$farm}", "a{$altitude->id}", "a{$origin->id}", "g{$pack}", "a{$weight->id}"], $order);

        $this->assertMatchesRegularExpression('/data-group="' . $farm . '">.*?Farm\s*<span class="group-row__count">2 attributes<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/data-group="' . $pack . '">.*?Pack\s*<span class="group-row__count">1 attribute<\/span>/s', $html);
        $this->assertStringContainsString('<a class="rowlink" href="' . route('admin.attributes.edit', $origin) . '">Origin</a>', $html);
        $this->assertMatchesRegularExpression('/<tr data-attribute="' . $origin->id . '".*?data-filterable="1".*?data-show-on-card="1".*?<span class="mono" data-products>2<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/<tr data-attribute="' . $weight->id . '".*?data-filterable="0".*?data-show-on-card="0".*?<span class="mono" data-products>0<\/span>/s', $html);
    }

    public function test_the_row_menu_edits_and_deletes_behind_a_confirm(): void
    {
        $attribute = $this->attribute('Origin');

        $html = $this->get(route('admin.attributes.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Actions for Origin"', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(route('admin.attributes.edit', $attribute), '/') . '" class="menu__item">.*?Edit<\/a>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.attributes.destroy', $attribute), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Origin\?"/s',
            $html,
        );
    }

    public function test_search_matches_the_attribute_or_its_group_and_offers_clear_search(): void
    {
        $this->attribute('Origin', 'Farm');
        $this->attribute('Weight', 'Pack');
        $this->attribute('Lens width', 'Frame');

        $html = $this->get(route('admin.attributes.index', ['search' => 'Orig']))->assertOk()->getContent();
        $this->assertStringContainsString('>Origin</a>', $html);
        $this->assertStringNotContainsString('>Weight</a>', $html);
        $this->assertStringContainsString('value="Orig"', $html);
        $this->assertStringContainsString('Clear search', $html);
        $this->assertStringNotContainsString('phead__line', $html);

        $html = $this->get(route('admin.attributes.index', ['search' => 'Pack']))->assertOk()->getContent();
        $this->assertStringContainsString('>Weight</a>', $html);
        $this->assertStringNotContainsString('>Origin</a>', $html);
        $this->assertStringNotContainsString('>Lens width</a>', $html);

        // A search sent as a list is ignored rather than failing the page.
        $this->get(route('admin.attributes.index', ['search' => ['Orig']]))->assertOk()->assertSee('>Lens width</a>', false);
    }

    public function test_the_empty_states(): void
    {
        // Nothing yet: the empty state holds the one primary, and there is nothing to search.
        $html = $this->get(route('admin.attributes.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No attributes yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);
        $this->assertMatchesRegularExpression('/<div class="empty">.*?<a href="' . preg_quote(route('admin.attributes.create'), '/') . '" class="btn btn--primary">.*?New attribute/s', $html);

        // A search that matches nothing keeps the search and offers to clear it.
        $this->attribute('Origin');
        $html = $this->get(route('admin.attributes.index', ['search' => 'Nothing']))->assertOk()->getContent();
        $this->assertStringContainsString('No attributes match this search', $html);
        $this->assertStringContainsString('type="search"', $html);
        $this->assertStringContainsString('Clear search', $html);
    }

    public function test_the_pager_offers_the_rows_choice_and_bounds_it(): void
    {
        foreach (range(1, 21) as $n) {
            $this->attribute(sprintf('Demo Attribute %02d', $n));
        }

        $this->get(route('admin.attributes.index'))->assertOk()
            ->assertSee('name="per"', false)
            ->assertSee('Demo Attribute 20')
            ->assertDontSee('Demo Attribute 21');
        $this->get(route('admin.attributes.index', ['per' => 50]))->assertOk()->assertSee('Demo Attribute 21');
        $this->get(route('admin.attributes.index', ['per' => 100000]))->assertOk()->assertDontSee('Demo Attribute 21');
        // The group's heading row repeats on the next page, with the group's full count.
        $this->get(route('admin.attributes.index', ['page' => 2]))->assertOk()
            ->assertSee('Demo Attribute 21')
            ->assertSee('<span class="group-row__count">21 attributes</span>', false);
    }

    public function test_the_new_attribute_page_creates_or_goes_back(): void
    {
        AttributeGroup::create(['name' => 'Farm']);

        $html = $this->get(route('admin.attributes.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New attribute</h1>', $html);
        $this->assertStringContainsString('<form id="attribute-form" method="POST"', $html);
        $this->assertStringContainsString('action="' . route('admin.attributes.store') . '"', $html);
        $this->assertStringContainsString('data-save-mode="page"', $html);
        preg_match('/<form id="attribute-form".*?<\/form>/s', $html, $form);
        $this->assertStringNotContainsString('name="_method"', $form[0]);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="attribute-form">\s*<svg[^>]*>.*?<\/svg>\s*Create attribute/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.attributes.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('More actions for', $html);
        $this->assertStringNotContainsString('ID <span class="mono">', $html);
        foreach (['Details', 'Where it shows'] as $title) {
            $this->assertMatchesRegularExpression('/<h2 class="sheet__title" id="attribute-[a-z]+-title">' . $title . '<\/h2>/', $html);
        }
        foreach (['name', 'group', 'sort_order'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
        }
        // The flags send their name only when ticked: no hidden zero beside them.
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="is_filterable" value="1" class="check"/', $html);
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="show_on_card" value="1" class="check"/', $html);
        $this->assertStringNotContainsString('name="is_filterable" value="0"', $html);
        $this->assertStringNotContainsString('name="show_on_card" value="0"', $html);
        // The group is typed, with the existing groups offered.
        $this->assertMatchesRegularExpression('/name="group"[^>]*list="attribute-groups"|list="attribute-groups"[^>]*name="group"/', $html);
        $this->assertMatchesRegularExpression('/<datalist id="attribute-groups">\s*<option value="Farm"><\/option>/', $html);
        $this->assertStringNotContainsString('role="tablist"', $html);
    }

    public function test_the_attribute_page_saves_and_deletes_from_its_header(): void
    {
        $attribute = $this->attribute('Origin', 'Farm', ['sort_order' => 3, 'is_filterable' => true]);
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Coffee', 'slug' => 'demo-coffee', 'sku' => 'DEMO-001', 'price' => 10]);
        $product->productAttributes()->create(['attribute_id' => $attribute->id, 'value' => 'Sagada']);

        $html = $this->get(route('admin.attributes.edit', $attribute))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Origin</h1>', $html);
        $this->assertStringContainsString('<span>ID <span class="mono">' . $attribute->id . '</span></span>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 product.</p>', $html);
        $this->assertStringContainsString('action="' . route('admin.attributes.update', $attribute) . '"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertMatchesRegularExpression('/name="name" value="Origin"/', $html);
        $this->assertMatchesRegularExpression('/name="group" value="Farm"/', $html);
        $this->assertMatchesRegularExpression('/name="sort_order" value="3"/', $html);
        $this->assertMatchesRegularExpression('/name="is_filterable" value="1"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="show_on_card" value="1"[^>]*checked/', $html);
        $this->assertStringContainsString('In filter addresses: origin', $html);
        $this->assertStringNotContainsString('data-discard', $html);
        $this->assertStringContainsString('aria-label="More actions for Origin"', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.attributes.destroy', $attribute), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Origin\?"/s',
            $html,
        );
    }

    public function test_a_refused_save_keeps_what_was_sent(): void
    {
        $this->attribute('Origin', 'Farm', ['is_filterable' => true]);
        $other = $this->attribute('Weight', 'Pack', ['is_filterable' => true]);

        $this->from(route('admin.attributes.edit', $other))
            ->put(route('admin.attributes.update', $other), ['name' => 'Origin', 'group' => 'Pack', 'show_on_card' => '1'])
            ->assertRedirect(route('admin.attributes.edit', $other))
            ->assertSessionHasErrors('name');

        $html = $this->get(route('admin.attributes.edit', $other))->assertOk()->getContent();

        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertDoesNotMatchRegularExpression('/name="is_filterable" value="1"[^>]*checked/', $html);
        $this->assertMatchesRegularExpression('/name="show_on_card" value="1"[^>]*checked/', $html);
    }
}
