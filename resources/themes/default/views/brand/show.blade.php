<x-store-layout :title="$brand->meta_title ?: $brand->name" :meta-description="$brand->meta_description">
    @include('partials.crumbs', ['vCrumbs' => [['Brands', route('brand.index')], [$brand->name, null]]])

    <section class="cat-hero">
        <div class="wrap brand-hero">
            @if ($brand->image)
                <img src="{{ \App\Support\Images\ImageCache::widthUrl($brand->image, 480) }}" alt="">
            @endif
            <div>
                <h1>{{ $brand->name }}</h1>
                @if (trim(strip_tags((string) $brand->description)) !== '')
                    <div class="cat-sub">{!! $brand->description !!}</div>
                @endif
            </div>
        </div>
    </section>

    @include('partials.listing', ['vNoBrandFilter' => true])
</x-store-layout>
