<x-store-layout title="Blog">
    @include('partials.crumbs', ['vCrumbs' => [['Blog', null]]])

    <section class="cat-hero">
        <div class="wrap">
            <h1>Blog</h1>
            {{-- The chosen category or tag rides along, so a search stays inside it. --}}
            <form class="search blog-search" method="get" action="{{ route('blog.index') }}" role="search">
                <svg class="i" aria-hidden="true"><use href="#i-search"/></svg>
                @foreach (['category', 'tag', 'view'] as $vKeep)
                    @if (is_string(request()->query($vKeep)) && request()->query($vKeep) !== '')
                        <input type="hidden" name="{{ $vKeep }}" value="{{ request()->query($vKeep) }}">
                    @endif
                @endforeach
                <label class="sr" for="blog-search">Search the blog</label>
                <input type="search" id="blog-search" name="q" value="{{ old('q', $search) }}" placeholder="Search posts" autocomplete="off"
                    minlength="{{ \Extensions\Blog\Models\BlogPost::SEARCH_MIN }}" maxlength="{{ \Extensions\Blog\Models\BlogPost::SEARCH_MAX }}"
                    @error('q') aria-invalid="true" aria-describedby="blog-search-error" @enderror>
            </form>
            @error('q')<p id="blog-search-error" class="field-error">{{ $message }}</p>@enderror
            @if ($search !== null)
                <p class="cat-sub" role="status">
                    {{ $posts->total() }} {{ Str::plural('post', $posts->total()) }} found for &ldquo;{{ $search }}&rdquo;.
                    <a class="text-link" href="{{ route('blog.index', array_filter(request()->only('category', 'tag', 'view'), 'is_string')) }}">Clear search</a>
                </p>
            @endif
        </div>
    </section>

    <div class="wrap listing @if ($categories->isEmpty() && $tags->isEmpty()) no-filters @endif">
        @if ($categories->isNotEmpty() || $tags->isNotEmpty())
            <aside class="filters blog-side" aria-label="Blog topics">
                @include('blog.partials.sidebar', compact('categories', 'tags'))
            </aside>
        @endif
        <div>
            @if ($posts->isNotEmpty())
                <div class="post-grid">
                    @foreach ($posts as $post)
                        @include('blog.partials.post-card', ['post' => $post])
                    @endforeach
                </div>
                {{ $posts->onEachSide(1)->links('partials.pager') }}
            @else
                <div class="empty">
                    <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-search"/></svg></span>
                    <h2>{{ $search !== null ? 'No posts match your search' : 'No posts yet' }}</h2>
                    <p>{{ $search !== null ? 'Try other words.' : 'Please check back soon.' }}</p>
                </div>
            @endif
        </div>
    </div>
</x-store-layout>
