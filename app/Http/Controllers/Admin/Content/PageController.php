<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PageController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';
        $status = $request->input('status');
        $status = in_array($status, ['active', 'inactive'], true) ? $status : '';
        $filtered = $search !== '' || $status !== '';

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 20);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;

        $pages = Page::query()
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%' . $search . '%'))
            ->when($status !== '', fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('sort_order')->orderBy('title')->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.content.pages.index', compact('pages', 'search', 'status', 'filtered'));
    }

    public function create()
    {
        return view('admin.content.pages.form', ['page' => null]);
    }

    public function store(Request $request)
    {
        $validated = $this->validatePage($request);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        $validated['store_id'] = (int) config('app.store_id', 1);
        $validated['is_active'] = $request->boolean('is_active');
        $validated['show_in_footer'] = $request->boolean('show_in_footer');

        Page::create($validated);

        return redirect()->route('admin.pages.index')
            ->with('success', 'Page created.');
    }

    public function edit(Page $page)
    {
        return view('admin.content.pages.form', compact('page'));
    }

    public function update(Request $request, Page $page)
    {
        $validated = $this->validatePage($request, $page);

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['title']);
        }

        $validated['is_active'] = $request->boolean('is_active');
        $validated['show_in_footer'] = $request->boolean('show_in_footer');

        $page->update($validated);

        return redirect()->route('admin.pages.edit', $page)
            ->with('success', 'Page updated.');
    }

    public function destroy(Page $page)
    {
        $page->delete();

        return redirect()->route('admin.pages.index')
            ->with('success', 'Page deleted.');
    }

    private function validatePage(Request $request, ?Page $page = null): array
    {
        return $request->validate([
            'title' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', $page ? Rule::unique('pages')->ignore($page->id) : 'unique:pages,slug'],
            'body' => 'nullable|string',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'is_active' => 'boolean',
            'show_in_footer' => 'boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);
    }
}
