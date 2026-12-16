<x-store-layout :title="$post->meta_title ?: $post->title" :meta-description="$post->meta_description">
    @php
        $vCrumbs = [['Blog', route('blog.index')]];
        if ($post->category) {
            $vCrumbs[] = [$post->category->name, route('blog.index', ['category' => $post->category->slug])];
        }
        $vCrumbs[] = [$post->title, null];
    @endphp
    @if ($post->featured_image)
        @section('og_image', \App\Support\Images\ImageCache::widthUrl($post->featured_image, 1440))
    @endif
    @include('partials.crumbs', ['vCrumbs' => $vCrumbs])

    <article class="wrap article">
        <header class="page-head">
            <h1>{{ $post->title }}</h1>
            <p class="post-meta">
                <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->format('j F Y') }}</time>
                @if ($post->category) &middot; <a class="text-link" href="{{ route('blog.index', ['category' => $post->category->slug]) }}">{{ $post->category->name }}</a> @endif
                @if ($settings['show_view_count'] ?? true) &middot; {{ number_format($post->view_count) }} {{ Str::plural('view', $post->view_count) }} @endif
            </p>
        </header>
        @if ($post->featured_image)
            <img class="article-img" src="{{ \App\Support\Images\ImageCache::widthUrl($post->featured_image, 1440) }}" srcset="{{ \App\Support\Images\ImageCache::widthSrcset($post->featured_image) }}" sizes="(max-width: 860px) 100vw, 820px" alt="">
        @endif
        <div class="prose">{!! $post->content !!}</div>
        @if ($post->tags->isNotEmpty())
            <ul class="subcats article-tags" aria-label="Tags">
                @foreach ($post->tags as $vTag)
                    <li><a href="{{ route('blog.index', ['tag' => $vTag->slug]) }}">{{ $vTag->name }}</a></li>
                @endforeach
            </ul>
        @endif
    </article>

    @if ($relatedPosts->isNotEmpty())
        <section class="sec" aria-labelledby="h-related-posts">
            <div class="wrap">
                <div class="sec-head"><h2 id="h-related-posts">Keep reading</h2></div>
                <div class="post-grid cols-4">
                    @foreach ($relatedPosts as $vRelated)
                        @include('blog.partials.post-card', ['post' => $vRelated, 'vCompact' => true])
                    @endforeach
                </div>
            </div>
        </section>
    @endif
</x-store-layout>
