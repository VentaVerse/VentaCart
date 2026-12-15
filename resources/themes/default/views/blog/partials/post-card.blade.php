{{-- A blog post in a grid. --}}
<article class="post">
    <a class="post-img" href="{{ route('blog.show', $post->slug) }}" tabindex="-1" aria-hidden="true">
        @if ($post->featured_image)
            <img src="{{ \App\Support\Images\ImageCache::widthUrl($post->featured_image, 480) }}" srcset="{{ \App\Support\Images\ImageCache::widthSrcset($post->featured_image) }}" sizes="(max-width: 767px) 100vw, 420px" alt="" loading="lazy">
        @else
            <svg class="i" aria-hidden="true"><use href="#i-image"/></svg>
        @endif
    </a>
    <p class="post-meta">
        <time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->format('j F Y') }}</time>
        @if ($post->category) &middot; {{ $post->category->name }} @endif
    </p>
    <h2 class="post-title"><a href="{{ route('blog.show', $post->slug) }}">{{ $post->title }}</a></h2>
    @if ($post->excerpt && empty($vCompact))<p class="post-excerpt">{{ $post->excerpt }}</p>@endif
</article>
