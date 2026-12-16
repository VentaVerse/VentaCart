<x-store-layout title="Brands">
    @include('partials.crumbs', ['vCrumbs' => [['Brands', null]]])

    <section class="cat-hero">
        <div class="wrap">
            <h1>Brands</h1>
        </div>
    </section>

    <div class="wrap">
        @if ($brands->isEmpty())
            <div class="empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-tag"/></svg></span>
                <h2>No brands yet</h2>
                <p>Please check back soon.</p>
            </div>
        @else
            <ul class="brand-grid">
                @foreach ($brands as $vBrand)
                    <li>
                        <a class="brand-tile" href="{{ route('brand.show', $vBrand) }}">
                            <span class="brand-logo">
                                @if ($vBrand->image)
                                    <img src="{{ \App\Support\Images\ImageCache::widthUrl($vBrand->image, 480) }}" alt="" loading="lazy">
                                @else
                                    <b aria-hidden="true">{{ mb_strtoupper(mb_substr($vBrand->name, 0, 1)) }}</b>
                                @endif
                            </span>
                            <span>{{ $vBrand->name }}</span>
                            @isset($vBrand->products_count)
                                <small class="cat-count">{{ $vBrand->products_count }} {{ Str::plural('product', $vBrand->products_count) }}</small>
                            @endisset
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-store-layout>
