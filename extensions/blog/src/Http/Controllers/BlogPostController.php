<?php

namespace Extensions\Blog\Http\Controllers;

use App\Http\Controllers\Controller;
use Extensions\Blog\Models\BlogCategory;
use Extensions\Blog\Models\BlogPost;
use App\Models\Tag;
use App\Support\Media\MediaImage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogPostController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        $category = $request->input('category_id');
        $category = is_scalar($category) && ctype_digit((string) $category) ? (string) $category : '';
        $status = $request->input('status');
        $status = in_array($status, ['published', 'draft'], true) ? $status : '';
        $filtered = $search !== '' || $category !== '' || $status !== '';

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 20);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;

        $posts = BlogPost::with('category')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%' . $search . '%'))
            ->when($category !== '', fn ($q) => $q->where('blog_category_id', (int) $category))
            ->when($status !== '', fn ($q) => $q->where('is_published', $status === 'published'))
            ->latest('published_at')->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
        $categories = BlogCategory::orderBy('sort_order')->get();

        return view('blog::blog.index', compact('posts', 'categories', 'search', 'category', 'status', 'filtered'));
    }

    public function create()
    {
        $categories = BlogCategory::orderBy('sort_order')->get();
        $tags = Tag::orderBy('name')->get();

        return view('blog::blog.form', [
            'post' => null,
            'categories' => $categories,
            'tags' => $tags,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:blog_posts,slug',
            'content' => 'required|string',
            'excerpt' => 'nullable|string|max:500',
            'featured_image' => ['nullable', 'string', 'max:255', new MediaImage()],
            'blog_category_id' => 'nullable|exists:blog_categories,id',
            'is_published' => 'boolean',
            'published_at' => 'nullable|date',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'tags' => 'nullable|array',
            'tags.*' => 'integer|distinct|exists:tags,id',
        ], ['tags.*.exists' => 'A chosen tag no longer exists. Choose the tags again.']);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        if (!empty($validated['is_published']) && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $tagIds = $validated['tags'] ?? [];
        unset($validated['tags']);

        $post = BlogPost::create($validated);
        $post->tags()->sync($tagIds);

        return redirect()->route('admin.blog.index')->with('success', 'Blog post created.');
    }

    public function edit(BlogPost $blog)
    {
        $blog->load('tags');
        $categories = BlogCategory::orderBy('sort_order')->get();
        $tags = Tag::orderBy('name')->get();

        return view('blog::blog.form', [
            'post' => $blog,
            'categories' => $categories,
            'tags' => $tags,
        ]);
    }

    public function update(Request $request, BlogPost $blog)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', Rule::unique('blog_posts', 'slug')->ignore($blog->id)],
            'content' => 'required|string',
            'excerpt' => 'nullable|string|max:500',
            'featured_image' => ['nullable', 'string', 'max:255', new MediaImage([$blog->featured_image])],
            'blog_category_id' => 'nullable|exists:blog_categories,id',
            'is_published' => 'boolean',
            'published_at' => 'nullable|date',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'tags' => 'nullable|array',
            'tags.*' => 'integer|distinct|exists:tags,id',
        ], ['tags.*.exists' => 'A chosen tag no longer exists. Choose the tags again.']);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        if (!empty($validated['is_published']) && !$blog->published_at && empty($validated['published_at'])) {
            $validated['published_at'] = now();
        }

        $tagIds = $validated['tags'] ?? [];
        unset($validated['tags']);

        $blog->update($validated);
        $blog->tags()->sync($tagIds);

        return redirect()->route('admin.blog.index')->with('success', 'Blog post updated.');
    }

    public function destroy(BlogPost $blog)
    {
        $blog->tags()->detach();
        $blog->delete();

        return redirect()->route('admin.blog.index')->with('success', 'Blog post deleted.');
    }
}
