{{-- A product in a grid or a row. Price and visibility come from core; the card only draws them.
     The list around it may set $vCardLines: what extensions add to its cards, read once for the list. --}}
@php
    $vImages = $product->images->sortBy('sort_order')->values();
    $vFirst = $product->image ?: $vImages->first()?->path;
    $vSecond = $vImages->first(fn ($img) => $img->path !== $vFirst)?->path;
    $vPrice = \App\Support\Pricing::display($product);
    $vUrl = route('product.show', $product->slug);
    $vSoldOut = $product->track_stock && ! $product->has_variants && (int) $product->quantity <= 0;
    $vQuickAdd = ! $product->has_variants && ! $vSoldOut;
    $vBadges = isset($badgeService) ? $badgeService->getBadgesForProduct($product) : [];
    $vIsNew = collect($vBadges)->contains('type', 'new');
    $vRating = ($product->reviews_count ?? 0) > 0 ? round((float) ($product->reviews_avg_rating ?? 0), 1) : null;
    $vThumb = \App\Support\Images\ImageCache::url($vFirst, 'product_thumb');
@endphp
<article class="card">
    <div class="card-media">
        <a class="card-link" href="{{ $vUrl }}" tabindex="-1" aria-hidden="true">
            @if ($vFirst)
                <img class="img-a" src="{{ \App\Support\Images\ImageCache::url($vFirst, 'product_card') }}" srcset="{{ \App\Support\Images\ImageCache::srcset($vFirst, 'product_card') }}" sizes="(max-width: 767px) 50vw, 320px" alt="" loading="lazy">
                @if ($vSecond)
                    <img class="img-b" src="{{ \App\Support\Images\ImageCache::url($vSecond, 'product_card') }}" alt="" loading="lazy">
                @endif
            @else
                <span class="card-ph"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></span>
            @endif
        </a>
        @if ($vPrice->isSpecial() || $vIsNew || $vSoldOut)
            <div class="badges">
                @if ($vSoldOut)
                    <span class="badge badge-out">Sold out</span>
                @elseif ($vPrice->isSpecial())
                    <span class="badge badge-sale">&minus;{{ $vPrice->savingPercent() }}%</span>
                @endif
                @if ($vIsNew)
                    <span class="badge">New</span>
                @endif
            </div>
        @endif
        <button class="card-wish" type="button" data-wish="{{ $product->id }}" aria-pressed="{{ in_array($product->id, $wishlistIds ?? [], true) ? 'true' : 'false' }}" aria-label="Save {{ $product->name }} to wishlist">
            <svg class="i" aria-hidden="true"><use href="#i-heart"/></svg>
        </button>
        @if ($vQuickAdd)
            <button class="card-add" type="button" data-add="{{ $product->id }}" data-name="{{ $product->name }}" data-img="{{ $vThumb }}" aria-label="Add {{ $product->name }} to cart">
                <svg class="i" aria-hidden="true"><use href="#i-plus"/></svg><span>Add</span>
            </button>
        @elseif (! $vSoldOut)
            <a class="card-add" href="{{ $vUrl }}" aria-label="Choose options for {{ $product->name }}">
                <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg><span>Choose</span>
            </a>
        @endif
    </div>
    <div class="card-body">
        @if ($product->relationLoaded('brand') && $product->brand)
            <p class="card-brand">{{ $product->brand->name }}</p>
        @endif
        <h3 class="card-title"><a href="{{ $vUrl }}">{{ $product->name }}</a></h3>
        @if (! empty($vCardLines[$product->id]))
            <div class="card__ext">{{ $vCardLines[$product->id] }}</div>
        @endif
        @if ($vRating)
            <span class="rating" aria-label="Rated {{ $vRating }} out of 5, {{ $product->reviews_count }} {{ Str::plural('review', $product->reviews_count) }}">
                <svg class="i" aria-hidden="true"><use href="#i-star"/></svg><b>{{ number_format($vRating, 1) }}</b><span>({{ $product->reviews_count }})</span>
            </span>
        @endif
        <p class="price">
            <span class="now @if ($vPrice->isSale()) is-sale @endif">{{ money($vPrice->price) }}</span>
            @if ($vPrice->isSale())
                <s>{{ money($vPrice->regularPrice) }}</s>
            @endif
        </p>
    </div>
</article>
