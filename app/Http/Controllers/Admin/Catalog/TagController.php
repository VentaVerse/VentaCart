<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TagController extends Controller
{
    public function index(Request $request)
    {
        // Blog posts are counted only while the Blog extension is installed;
        // it attaches the relation to Tag when it boots. isRelation() is how
        // core asks without naming the extension.
        $showBlogPosts = (new Tag)->isRelation('blogPosts');

        $counts = ['products'];
        if ($showBlogPosts) {
            $counts[] = 'blogPosts';
        }

        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 50);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 50;

        $tags = Tag::withCount($counts)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%' . $search . '%'))
            ->orderBy('name')->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.catalog.tags.index', compact('tags', 'showBlogPosts', 'search'));
    }

    public function create()
    {
        return view('admin.catalog.tags.form', ['tag' => null]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:tags,name',
        ]);

        $validated['slug'] = Str::slug($validated['name']);

        Tag::create($validated);

        return redirect()->route('admin.tags.index')->with('success', 'Tag created.');
    }

    public function edit(Tag $tag)
    {
        // The page's line says where the tag is used; blog posts count only while Blog is installed.
        $tag->loadCount($tag->isRelation('blogPosts') ? ['products', 'blogPosts'] : ['products']);

        return view('admin.catalog.tags.form', compact('tag'));
    }

    public function update(Request $request, Tag $tag)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('tags', 'name')->ignore($tag->id)],
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        $tag->update($validated);

        return redirect()->route('admin.tags.index')->with('success', 'Tag updated.');
    }

    public function destroy(Tag $tag)
    {
        $tag->products()->detach();
        if ($tag->isRelation('blogPosts')) {
            $tag->blogPosts()->detach();
        }
        $tag->delete();

        return redirect()->route('admin.tags.index')->with('success', 'Tag deleted.');
    }
}
