{{-- Category row: pictures and names, linking to each category. --}}
@php $vCategories = $section['categories'] ?? collect(); $vId = 'h-sec-' . $section['id']; @endphp
@if ($vCategories->isNotEmpty())
    <section class="sec" @if (! empty($section['heading'])) aria-labelledby="{{ $vId }}" @endif>
        <div class="wrap">
            @if (! empty($section['heading']))
                <div class="sec-head"><h2 id="{{ $vId }}">{{ $section['heading'] }}</h2></div>
            @endif
            <ul class="cat-grid cat-grid-{{ min(6, max(3, $vCategories->count())) }}">
                @foreach ($vCategories as $vCategory)
                    <li>
                        <a class="cat" href="{{ route('category.show', $vCategory->slug) }}">
                            <span class="cat-img">
                                @if ($vCategory->image)
                                    <img src="{{ \App\Support\Images\ImageCache::widthUrl($vCategory->image, 480) }}" alt="" loading="lazy">
                                @else
                                    <svg class="i" aria-hidden="true"><use href="#i-grid"/></svg>
                                @endif
                            </span>
                            <span class="cat-name">{{ $vCategory->name }}</span>
                            @if (isset($vCategory->products_count))
                                <span class="cat-count">{{ $vCategory->products_count }} {{ Str::plural('item', $vCategory->products_count) }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
