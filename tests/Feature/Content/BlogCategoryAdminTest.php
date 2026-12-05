<?php

namespace Tests\Feature\Content;

use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\Blog\Models\BlogCategory;
use Extensions\Blog\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The blog categories list and record drawn with the admin UI kit: New category in the header,
 * each category with its slug, posts and order and a row menu that deletes behind the kit's
 * confirm; the record with Details, Save in the header, and Delete in the
 * overflow menu. The writes are as before.
 */
class BlogCategoryAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        app(ExtensionManager::class)->install('blog');
        app(ExtensionManager::class)->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    public function test_the_list_shows_each_category_with_its_posts_and_menu(): void
    {
        $guides = BlogCategory::create(['name' => 'Guides', 'slug' => 'guides', 'sort_order' => 2]);
        $news = BlogCategory::create(['name' => 'News', 'slug' => 'news', 'sort_order' => 1]);
        BlogPost::create(['title' => 'Hello', 'slug' => 'hello', 'content' => 'x', 'blog_category_id' => $news->id]);

        $html = $this->get(route('admin.blog-categories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Blog categories</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">2 categories.</p>', $html);
        $this->assertMatchesRegularExpression('/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.blog-categories.create'), '/') . '" class="btn btn--primary">.*?New category/s', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertStringNotContainsString('v-table', $html);

        preg_match_all('/<tr data-blog-category="(\d+)"/', $html, $rows);
        $this->assertSame([(string) $news->id, (string) $guides->id], $rows[1]);
        $this->assertMatchesRegularExpression('/<tr data-blog-category="' . $news->id . '">.*?<span class="mono" data-posts>1<\/span>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.blog-categories.destroy', $news), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete News\?"/s',
            $html,
        );
    }

    public function test_the_empty_list_offers_the_first_category(): void
    {
        $html = $this->get(route('admin.blog-categories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('No blog categories yet', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);
    }

    public function test_the_record_creates_saves_and_deletes(): void
    {
        $html = $this->get(route('admin.blog-categories.create'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">New category</h1>', $html);
        $this->assertStringContainsString('<form id="blog-category-form" method="POST"', $html);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="blog-category-form">\s*<svg[^>]*>.*?<\/svg>\s*Create category/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.blog-categories.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);

        $this->post(route('admin.blog-categories.store'), ['name' => 'How to', 'sort_order' => 3])
            ->assertRedirect(route('admin.blog-categories.index'));
        $category = BlogCategory::where('name', 'How to')->firstOrFail();
        $this->assertSame('how-to', $category->slug);

        $html = $this->get(route('admin.blog-categories.edit', $category))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">How to</h1>', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertStringContainsString('aria-label="More actions for How to"', $html);
        foreach (['name', 'slug', 'sort_order'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, $field);
        }

        $this->put(route('admin.blog-categories.update', $category), ['name' => 'Guides', 'slug' => '', 'sort_order' => 1])
            ->assertRedirect(route('admin.blog-categories.index'));
        $this->assertSame('guides', $category->fresh()->slug);

        $this->delete(route('admin.blog-categories.destroy', $category))->assertRedirect(route('admin.blog-categories.index'));
        $this->assertSame(0, BlogCategory::count());
    }

    public function test_a_refused_save_keeps_what_was_sent(): void
    {
        BlogCategory::create(['name' => 'News', 'slug' => 'news', 'sort_order' => 0]);
        $other = BlogCategory::create(['name' => 'Guides', 'slug' => 'guides', 'sort_order' => 1]);

        $this->from(route('admin.blog-categories.edit', $other))
            ->put(route('admin.blog-categories.update', $other), ['name' => 'Guides and tips', 'slug' => 'news'])
            ->assertSessionHasErrors('slug');

        $html = $this->get(route('admin.blog-categories.edit', $other))->assertOk()->getContent();
        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertMatchesRegularExpression('/name="name" value="Guides and tips"/', $html);
    }
}
