{{-- Blog categories and tags. --}}
@if ($categories->isNotEmpty())
    <details class="fgroup" open>
        <summary>Categories<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
        <div class="fbody">
            <a class="check @if (! request('category')) is-current @endif" href="{{ route('blog.index') }}"><span>All posts</span></a>
            @foreach ($categories as $vCat)
                <a class="check @if (request('category') === $vCat->slug) is-current @endif" href="{{ route('blog.index', ['category' => $vCat->slug]) }}"><span>{{ $vCat->name }}</span><small>{{ $vCat->posts_count }}</small></a>
            @endforeach
        </div>
    </details>
@endif
@if ($tags->isNotEmpty())
    <details class="fgroup" open>
        <summary>Tags<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
        <div class="fbody subcats tag-cloud">
            @foreach ($tags as $vTag)
                <a href="{{ route('blog.index', ['tag' => $vTag->slug]) }}" @if (request('tag') === $vTag->slug) aria-current="true" @endif>{{ $vTag->name }}</a>
            @endforeach
        </div>
    </details>
@endif
