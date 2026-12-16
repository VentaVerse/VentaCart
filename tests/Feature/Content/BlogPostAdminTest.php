<?php

namespace Tests\Feature\Content;

use App\Models\Setting;
use App\Models\Store;
use App\Models\Tag;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\Blog\Models\BlogCategory;
use Extensions\Blog\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Blog extension's admin pages drawn with the admin UI kit: the posts list with its search,
 * category and status filters, row menus and pager; the post record in the editor shape (title,
 * body and excerpt in the main column; Status, Address, Organize, Featured image and SEO in the
 * side column); and the settings page. The writes are as before.
 */
class BlogPostAdminTest extends TestCase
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

    public function test_the_post_list_links_to_blog_categories(): void
    {
        $this->get(route('admin.blog.index'))->assertOk()
            ->assertSee('href="'.route('admin.blog-categories.index').'"', false)
            ->assertSee('>Categories<', false);
    }

    private function blogPost(string $title, bool $published = true, ?BlogCategory $category = null): BlogPost
    {
        return BlogPost::create([
            'title' => $title, 'slug' => \Illuminate\Support\Str::slug($title), 'content' => '<p>Body</p>',
            'is_published' => $published, 'published_at' => $published ? now()->subDay() : null,
            'blog_category_id' => $category?->id,
        ]);
    }

    public function test_the_list_shows_each_post_with_its_menu_and_the_extension_actions(): void
    {
        $news = BlogCategory::create(['name' => 'News', 'slug' => 'news', 'sort_order' => 0]);
        $hello = $this->blogPost('Hello from Demo Store', true, $news);
        $draft = $this->blogPost('Draft notes', false);

        $html = $this->get(route('admin.blog.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Blog posts</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">2 posts.</p>', $html);
        $this->assertStringContainsString('data-ext-main="disable"', $html);
        $this->assertStringContainsString('href="' . route('admin.blog-categories.index') . '"', $html);
        $this->assertStringContainsString('href="' . route('admin.blog.settings') . '"', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(route('admin.blog.create'), '/') . '" class="btn btn--primary">.*?New post/s', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);

        $this->assertStringContainsString('<a class="pname__name rowlink" href="' . route('admin.blog.edit', $hello) . '">Hello from Demo Store</a>', $html);
        $this->assertMatchesRegularExpression('/<tr data-post="' . $hello->id . '">.*?News.*?badge--good">Published</s', $html);
        $this->assertMatchesRegularExpression('/<tr data-post="' . $draft->id . '">.*?None.*?badge--warn">Draft<.*?Not yet/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.blog.destroy', $hello), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Hello from Demo Store\?"/s',
            $html,
        );
    }

    public function test_search_category_and_status_narrow_the_list(): void
    {
        $news = BlogCategory::create(['name' => 'News', 'slug' => 'news', 'sort_order' => 0]);
        $this->blogPost('Hello from Demo Store', true, $news);
        $this->blogPost('Draft notes', false);

        $this->get(route('admin.blog.index', ['search' => ' Draft ']))->assertOk()
            ->assertSee('>Draft notes</a>', false)->assertDontSee('>Hello from Demo Store</a>', false)->assertSee('Clear filters');
        $this->get(route('admin.blog.index', ['category_id' => $news->id]))->assertOk()
            ->assertSee('>Hello from Demo Store</a>', false)->assertDontSee('>Draft notes</a>', false);
        $this->get(route('admin.blog.index', ['status' => 'draft']))->assertOk()
            ->assertSee('>Draft notes</a>', false)->assertDontSee('>Hello from Demo Store</a>', false);
        $this->get(route('admin.blog.index', ['search' => ['x'], 'category_id' => 'x', 'status' => 'gone']))->assertOk()
            ->assertSee('>Draft notes</a>', false)->assertSee('>Hello from Demo Store</a>', false);
        $this->get(route('admin.blog.index', ['search' => 'Nothing']))->assertOk()->assertSee('No posts match');
    }

    public function test_the_empty_list_offers_the_first_post(): void
    {
        $html = $this->get(route('admin.blog.index'))->assertOk()->getContent();

        $this->assertStringContainsString('No blog posts yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertMatchesRegularExpression('/<div class="empty">.*?<a href="' . preg_quote(route('admin.blog.create'), '/') . '" class="btn btn--primary">.*?New post/s', $html);
    }

    public function test_the_new_post_record_is_an_editor_with_a_side_column(): void
    {
        BlogCategory::create(['name' => 'News', 'slug' => 'news', 'sort_order' => 0]);
        $tag = Tag::create(['name' => 'Guide', 'slug' => 'guide']);

        $html = $this->get(route('admin.blog.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New post</h1>', $html);
        $this->assertStringContainsString('<form id="post-form" method="POST"', $html);
        $this->assertStringContainsString('action="' . route('admin.blog.store') . '"', $html);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="post-form">\s*<svg[^>]*>.*?<\/svg>\s*Create post/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.blog.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringContainsString('<div class="pform pform--record pform--main-first">', $html);

        preg_match('/<div class="pform__main">(.*?)<aside class="pform__side"/s', $html, $main);
        foreach (['title', 'excerpt'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $main[1], $field);
        }
        $this->assertStringContainsString('name="content" rows="18" data-editor="post"', $main[1]);
        preg_match('/<aside class="pform__side"[^>]*>(.*?)<\/aside>/s', $html, $side);
        preg_match_all('/<h2 class="sheet__title"[^>]*>([^<]+)<\/h2>/', $side[1], $cards);
        $this->assertSame(['Status', 'Address', 'Organize', 'Featured image', 'SEO'], $cards[1]);
        foreach (['is_published', 'published_at', 'slug', 'blog_category_id', 'tags[]', 'featured_image', 'meta_title', 'meta_description'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $side[1], $field);
        }

        $this->post(route('admin.blog.store'), [
            'title' => 'First steps', 'content' => '<p>Hello</p>', 'is_published' => '1', 'tags' => [$tag->id],
        ])->assertRedirect(route('admin.blog.index'));
        $post = BlogPost::where('title', 'First steps')->firstOrFail();
        $this->assertSame('first-steps', $post->slug);
        $this->assertNotNull($post->published_at);
        $this->assertSame([$tag->id], $post->tags()->pluck('tags.id')->all());
    }

    public function test_the_post_record_saves_and_deletes_from_its_header(): void
    {
        $post = $this->blogPost('Hello from Demo Store');

        $html = $this->get(route('admin.blog.edit', $post))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Hello from Demo Store</h1>', $html);
        $this->assertStringContainsString('<span>ID <span class="mono">' . $post->id . '</span></span>', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertStringNotContainsString('data-discard', $html);
        $address = route('blog.show', $post->slug);
        $this->assertStringContainsString('href="' . $address . '" target="_blank" rel="noopener">' . $address . '</a>', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote($address, '/') . '" class="menu__item" target="_blank" rel="noopener">.*?View in store<\/a>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.blog.destroy', $post), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Hello from Demo Store\?"/s',
            $html,
        );

        $this->put(route('admin.blog.update', $post), ['title' => 'Hello again', 'slug' => '', 'content' => '<p>New</p>', 'is_published' => '0'])
            ->assertRedirect(route('admin.blog.index'));
        $post->refresh();
        $this->assertSame('hello-again', $post->slug);
        $this->assertFalse($post->is_published);

        // A draft has no live address to open.
        $html = $this->get(route('admin.blog.edit', $post))->assertOk()->getContent();
        $this->assertStringNotContainsString('View in store', $html);

        $this->delete(route('admin.blog.destroy', $post))->assertRedirect(route('admin.blog.index'));
        $this->assertSame(0, BlogPost::count());
    }

    public function test_a_refused_save_keeps_what_was_sent(): void
    {
        $post = $this->blogPost('Hello from Demo Store');

        $this->from(route('admin.blog.edit', $post))
            ->put(route('admin.blog.update', $post), ['title' => 'Hello again', 'content' => ''])
            ->assertRedirect(route('admin.blog.edit', $post))
            ->assertSessionHasErrors('content');

        $html = $this->get(route('admin.blog.edit', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-save-failed', $html);
        $this->assertStringContainsString('data-start-dirty', $html);
        $this->assertMatchesRegularExpression('/name="title" value="Hello again"/', $html);
        $this->assertSame('Hello from Demo Store', $post->fresh()->title);
    }

    public function test_the_settings_page_is_a_kit_form(): void
    {
        $html = $this->get(route('admin.blog.settings'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Blog settings</h1>', $html);
        $this->assertStringContainsString('<form id="blog-settings-form"', $html);
        $this->assertStringContainsString('action="' . route('admin.blog.settings.update') . '"', $html);
        $this->assertStringContainsString('data-ext-main="disable"', $html);
        foreach (['posts_per_page', 'default_view', 'excerpt_length', 'show_view_count', 'show_related_articles'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html, $field);
        }
        $this->assertStringNotContainsString('v-head', $html);

        $this->post(route('admin.blog.settings.update'), [
            'posts_per_page' => 9, 'default_view' => 'list', 'excerpt_length' => 120, 'show_view_count' => '1', 'show_related_articles' => '0',
        ])->assertRedirect(route('admin.blog.settings'));
        $this->assertSame('1', Setting::where('group', 'blog')->where('key', 'show_view_count')->value('value'));
        $html = $this->get(route('admin.blog.settings'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input[^>]*id="f-show-view-count"[^>]*>/', $html);
        preg_match('/<input[^>]*id="f-show-view-count"[^>]*>/', $html, $switch);
        $this->assertStringContainsString('checked', $switch[0]);
        preg_match('/<input[^>]*id="f-show-related-articles"[^>]*>/', $html, $related);
        $this->assertStringNotContainsString('checked', $related[0]);
    }

    public function test_the_blog_home_lands_on_the_posts(): void
    {
        $this->get(route('admin.blog.home'))->assertRedirect(route('admin.blog.index'));
    }

    public function test_a_tag_that_does_not_exist_is_refused_on_its_field(): void
    {
        $post = $this->blogPost('Hello');
        $typed = ['title' => 'Hello again', 'content' => '<p>Body</p>', 'tags' => [999]];

        $this->post(route('admin.blog.store'), $typed)->assertSessionHasErrors('tags.0');
        $this->put(route('admin.blog.update', $post), $typed)->assertSessionHasErrors('tags.0');

        $this->assertSame(['Hello'], BlogPost::pluck('title')->all());

        Tag::create(['name' => 'Demo', 'slug' => 'demo']);
        $this->from(route('admin.blog.create'))->followingRedirects()->post(route('admin.blog.store'), $typed)
            ->assertSee('A chosen tag no longer exists. Choose the tags again.');
    }
}
