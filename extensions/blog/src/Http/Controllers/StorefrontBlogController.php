<?php

namespace Extensions\Blog\Http\Controllers;

use App\Http\Controllers\Controller;
use Extensions\Blog\Http\Requests\BlogIndexRequest;
use Extensions\Blog\Models\BlogCategory;
use Extensions\Blog\Models\BlogPost;
use App\Models\Tag;
use App\Services\ThemeService;

class StorefrontBlogController extends Controller
{
    public function index(BlogIndexRequest $request, ThemeService $theme)
    {
        $settings = $theme->getGroup('blog');
        // Within the settings form's range, so a stored value the form would
        // reject (blank, zero, text) cannot break or flood the page.
        $stored = $settings['posts_per_page'] ?? null;
        $perPage = is_numeric($stored) ? max(4, min(48, (int) $stored)) : 12;

        $query = BlogPost::query()->published()->with('category', 'tags');

        $search = $request->search();
        if ($search !== null) {
            $query->matching($search);
        }

        if ($request->filled('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->input('category')));
        }

        if ($request->filled('tag')) {
            $query->whereHas('tags', fn ($q) => $q->where('slug', $request->input('tag')));
        }

        // The order a theme or link asks for: newest (the default), oldest, or by title.
        match ($request->query('sort')) {
            'oldest' => $query->oldest('published_at')->orderBy('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            default => $query->latest('published_at')->orderByDesc('id'),
        };
        $posts = $query->paginate($perPage)->withQueryString();

        $categories = BlogCategory::withCount(['posts' => function ($q) {
            $q->where('is_published', true)->where('published_at', '<=', now());
        }])->orderBy('sort_order')->get();

        $tags = Tag::whereHas('blogPosts', function ($q) {
            $q->where('is_published', true)->where('published_at', '<=', now());
        })->orderBy('name')->get();

        $view = $request->input('view', $settings['default_view'] ?? 'grid');

        $page = (int) request()->query('page', 1);
        view()->share('canonical', route('blog.index') . ($page > 1 ? '?page=' . $page : ''));
        // Search results are not pages of their own for search engines.
        if ($search !== null) {
            view()->share('robotsMeta', 'noindex, follow');
        }

        return view('blog.index', compact('posts', 'categories', 'tags', 'view', 'settings', 'search'));
    }

    public function show(BlogPost $post, ThemeService $theme)
    {
        if (!$post->is_published) {
            abort(404);
        }

        $post->increment('view_count');
        $post->load('category', 'tags');

        $settings = $theme->getGroup('blog');

        $relatedPosts = collect();
        if ($settings['show_related_articles'] ?? true) {
            $tagIds = $post->tags->pluck('id');
            $relatedPosts = BlogPost::where('is_published', true)
                ->where('id', '!=', $post->id)
                ->where('published_at', '<=', now())
                ->where(function ($q) use ($post, $tagIds) {
                    $q->where('blog_category_id', $post->blog_category_id);
                    if ($tagIds->isNotEmpty()) {
                        $q->orWhereHas('tags', fn ($q2) => $q2->whereIn('tags.id', $tagIds));
                    }
                })
                ->latest('published_at')
                ->limit(4)
                ->get();
        }

        $ogTitle = $post->og_title ?: null;
        $ogDescription = $post->og_description ?: null;

        view()->share('canonical', route('blog.show', $post->slug));

        return view('blog.show', compact('post', 'relatedPosts', 'settings', 'ogTitle', 'ogDescription'));
    }
}
