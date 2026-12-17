<x-store-layout title="Wishlist">
    @php
        $badgeService = app(\App\Services\BadgeService::class);
        $vCardLines = \App\Support\ProductCardLines::for($products);
    @endphp
    @include('partials.crumbs', ['vCrumbs' => [['Wishlist', null]]])

    <section class="cat-hero">
        <div class="wrap">
            <h1>Wishlist</h1>
            @if ($products->isNotEmpty())
                <p class="cat-sub">{{ $products->count() }} saved {{ Str::plural('product', $products->count()) }}</p>
            @endif
        </div>
    </section>

    <div class="wrap wishlist" data-wishlist-page>
        @if ($products->isNotEmpty())
            <div class="plp-grid cols-4">
                @foreach ($products as $product)
                    @include('partials.product-card', ['product' => $product])
                @endforeach
            </div>
        @else
            <div class="empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-heart"/></svg></span>
                <h2>Nothing saved yet</h2>
                <p>Tap the heart on any product to keep it here for later.</p>
                <a class="btn btn-primary" href="{{ route('home') }}">Browse the store</a>
            </div>
        @endif
    </div>
</x-store-layout>
