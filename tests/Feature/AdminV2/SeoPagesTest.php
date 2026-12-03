<?php

namespace Tests\Feature\AdminV2;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Extensions\Seo\Models\NotFoundLog;
use Extensions\Seo\Models\Redirect;
use Extensions\Seo\Models\SeoSuggestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The SEO pages, drawn with the admin UI kit: each one in the kit's settings shell, with the SEO
 * pages listed beside it in four groups, and no earlier styles. The overview's figures, the review
 * queue's cards and bulk bar, the lists' toolbars and pagers, the redirect row editor and the
 * engine settings' sheets.
 */
class SeoPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // SEO is an extension: its pages and models exist only while installed and enabled.
        app(\App\Services\ExtensionManager::class)->install('seo');
        app(\App\Services\ExtensionManager::class)->bootEnabled();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(User::factory()->create());
    }

    private function assertKitSeoPage(string $url, string $heading): string
    {
        $html = $this->get($url)->assertOk()->getContent();

        $this->assertStringContainsString('data-settings-shell', $html, $url);
        $this->assertStringContainsString('<nav aria-label="SEO">', $html, $url);
        $this->assertStringContainsString('<h1 class="phead__title">'.$heading.'</h1>', $html, $url);
        $this->assertStringNotContainsString('v-head', $html, $url);
        $this->assertStringNotContainsString('v-embed', $html, $url);
        $this->assertStringNotContainsString('v-table', $html, $url);
        $this->assertMatchesRegularExpression('/<a href="'.preg_quote(strtok($url, '?'), '/').'"[^>]*aria-current="page"/', $html, $url);

        return $html;
    }

    public function test_the_overview_has_the_figures_the_task_and_the_grouped_list(): void
    {
        $html = $this->assertKitSeoPage(route('admin.extensions.seo.dashboard'), 'Overview');

        $this->assertSame(4, substr_count($html, 'class="stat__label"'));
        $this->assertStringContainsString('Meta coverage', $html);
        $this->assertStringContainsString('Scheduled generation', $html);
        $this->assertStringContainsString('Search Console is not connected', $html);
        $order = array_map(fn ($label) => strpos($html, '>'.$label.'</p>'), ['Work', 'Content', 'Traffic', 'Setup']);
        $this->assertNotContains(false, $order);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order);
    }

    public function test_review_queue_shows_the_diff_and_the_bulk_bar(): void
    {
        $suggestion = SeoSuggestion::create([
            'entity_type' => 'product', 'entity_id' => 1,
            'current_meta_title' => 'Old Title', 'suggested_meta_title' => 'New Better Title',
            'status' => 'pending', 'generated_at' => now(),
        ]);

        $html = $this->assertKitSeoPage(route('admin.extensions.seo.review'), 'Review queue');

        $this->assertStringContainsString('Old Title', $html);
        $this->assertStringContainsString('New Better Title', $html);
        $this->assertStringContainsString('data-bulk-scope', $html);
        $this->assertStringContainsString('class="bulk"', $html);
        $this->assertStringContainsString('name="ids[]" value="'.$suggestion->id.'" form="seo-bulk-accept" data-row-check', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.seo.bulk-accept').'"', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.seo.accept', $suggestion).'"', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.seo.reject', $suggestion).'"', $html);
        $this->assertStringContainsString('<p class="phead__line">1 suggestion waiting.</p>', $html);
    }

    public function test_bulk_accept_takes_the_checked_ids(): void
    {
        $a = SeoSuggestion::create(['entity_type' => 'product', 'entity_id' => 1, 'suggested_meta_title' => 'A', 'status' => 'pending', 'generated_at' => now()]);
        $b = SeoSuggestion::create(['entity_type' => 'product', 'entity_id' => 2, 'suggested_meta_title' => 'B', 'status' => 'pending', 'generated_at' => now()]);

        $this->post(route('admin.extensions.seo.bulk-accept'), ['ids' => [$a->id]])->assertRedirect();

        $this->assertNotSame('pending', $a->fresh()->status);
        $this->assertSame('pending', $b->fresh()->status);
    }

    public function test_the_content_list_has_its_toolbar_rows_and_pager(): void
    {
        Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10, 'is_active' => true, 'meta_title' => 'Demo Pedal for sale']);

        $html = $this->assertKitSeoPage(route('admin.extensions.seo.entities', 'products'), 'Products');

        $this->assertStringContainsString('data-list-filter="seo_status"', $html);
        $this->assertStringContainsString('Demo Pedal for sale', $html);
        $this->assertStringContainsString('class="pager"', $html);
        $this->assertStringContainsString('table--phone-scroll', $html);

        $html = $this->get(route('admin.extensions.seo.entities', ['type' => 'products', 'search' => 'nothing-like-this']))->assertOk()->getContent();
        $this->assertStringContainsString('Nothing matches', $html);
    }

    public function test_the_pages_list_opens_with_the_home_page(): void
    {
        $html = $this->assertKitSeoPage(route('admin.extensions.seo.entities', 'pages'), 'Pages');
        $this->assertStringContainsString('Home page', $html);
    }

    public function test_redirects_add_form_list_and_row_editor(): void
    {
        $redirect = Redirect::create(['source_path' => '/old-page', 'destination_path' => '/new-page', 'status_code' => 301, 'is_active' => true]);

        $html = $this->assertKitSeoPage(route('admin.extensions.seo.redirects.index', ['source_path' => '/missing']), 'Redirects');

        $this->assertStringContainsString('action="'.route('admin.extensions.seo.redirects.store').'"', $html);
        $this->assertMatchesRegularExpression('/name="source_path" value="\/missing"/', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.seo.redirects.update', $redirect).'"', $html);
        $this->assertStringContainsString('id="r'.$redirect->id.'-source" type="text" name="source_path" value="/old-page"', $html);
        $this->assertStringContainsString('data-confirm="Delete the redirect from /old-page?"', $html);

        // A refused add shows the banner, and the rows keep their own values.
        $this->from(route('admin.extensions.seo.redirects.index'))
            ->post(route('admin.extensions.seo.redirects.store'), ['source_path' => 'no-slash', 'status_code' => 301])
            ->assertRedirect(route('admin.extensions.seo.redirects.index'));
        $html = $this->get(route('admin.extensions.seo.redirects.index'))->assertOk()->getContent();
        $this->assertStringContainsString('That redirect was not saved.', $html);
        $this->assertStringContainsString('id="r'.$redirect->id.'-source" type="text" name="source_path" value="/old-page"', $html);
    }

    public function test_the_404_log_has_its_figures_sorts_and_row_actions(): void
    {
        $log = NotFoundLog::create(['path' => '/missing-page', 'hits' => 7, 'first_hit_at' => now()->subDays(3), 'last_hit_at' => now()]);

        $html = $this->assertKitSeoPage(route('admin.extensions.seo.not-found.index'), '404s');

        $this->assertSame(2, substr_count($html, 'class="stat__label"'));
        $this->assertStringContainsString('/missing-page', $html);
        $this->assertStringContainsString('href="'.route('admin.extensions.seo.redirects.index', ['source_path' => '/missing-page']).'"', $html);
        $this->assertStringContainsString('action="'.route('admin.extensions.seo.not-found.destroy', $log).'"', $html);
        $this->assertStringContainsString('name="older_than_days" value="30"', $html);
    }

    public function test_the_engine_settings_are_sheets_in_one_form_and_never_show_the_key(): void
    {
        \App\Models\Setting::updateOrCreate(['group' => 'seo', 'key' => 'claude_api_key'], ['value' => \Illuminate\Support\Facades\Crypt::encryptString('demo-secret-key-1234')]);

        $html = $this->assertKitSeoPage(route('admin.extensions.seo.settings'), 'Engine settings');

        $this->assertStringContainsString('id="seo-engine-form"', $html);
        $this->assertStringContainsString('class="set-sheet"', $html);
        $this->assertStringContainsString('ends in 1234', $html);
        $this->assertStringNotContainsString('demo-sec', $html);
        $this->assertStringContainsString('form="test-claude-form"', $html);
        $this->assertStringContainsString('form="test-gsc-form"', $html);
    }

    public function test_every_other_seo_page_is_a_kit_page(): void
    {
        foreach ([
            [route('admin.extensions.seo.slugs'), 'Slugs'],
            [route('admin.extensions.seo.search-console'), 'Search Console'],
            [route('admin.extensions.seo.strategy'), 'Strategy'],
            [route('admin.extensions.seo.entities', 'categories'), 'Categories'],
            [route('admin.extensions.seo.entities', 'brands'), 'Brands'],
        ] as [$url, $heading]) {
            $this->assertKitSeoPage($url, $heading);
        }
    }
}
