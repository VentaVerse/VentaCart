<x-store-layout title="Sitemap">
    @include('partials.crumbs', ['vCrumbs' => [['Sitemap', null]]])

    <div class="wrap">
        <header class="page-head"><h1>Sitemap</h1>
            <p>{{ $productCount }} {{ Str::plural('product', $productCount) }} across {{ $categories->count() }} {{ Str::plural('category', $categories->count()) }} and {{ $brands->count() }} {{ Str::plural('brand', $brands->count()) }}.</p>
        </header>

        <div class="map-grid">
            <section>
                <h2>Pages</h2>
                <ul>
                    <li><a href="{{ route('home') }}">Home</a></li>
                    <li><a href="{{ route('contact') }}">Contact us</a></li>
                    @foreach ($pages as $vPage)
                        <li><a href="{{ route('page.show', $vPage->slug) }}">{{ $vPage->title }}</a></li>
                    @endforeach
                </ul>
            </section>
            <section>
                <h2>Account</h2>
                <ul>
                    <li><a href="{{ route('customer.login') }}">Sign in</a></li>
                    <li><a href="{{ route('customer.register') }}">Create an account</a></li>
                    <li><a href="{{ route('wishlist.index') }}">Wishlist</a></li>
                </ul>
            </section>
            @if ($blogPosts->isNotEmpty() && Route::has('blog.index'))
                <section>
                    <h2>Blog</h2>
                    <ul>
                        <li><a href="{{ route('blog.index') }}">All posts</a></li>
                        @foreach ($blogPosts as $vPost)
                            <li><a href="{{ route('blog.show', $vPost->slug) }}">{{ $vPost->title }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <section class="map-wide">
                <h2>Categories</h2>
                <ul class="map-cols">
                    @foreach ($categories as $vCategory)
                        <li>
                            <a href="{{ route('category.show', $vCategory->slug) }}"><b>{{ $vCategory->name }}</b></a>
                            @if ($vCategory->children->isNotEmpty())
                                <ul>
                                    @foreach ($vCategory->children as $vChild)
                                        <li><a href="{{ route('category.show', $vChild->slug) }}">{{ $vChild->name }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
            @if ($brands->isNotEmpty())
                <section class="map-wide">
                    <h2>Brands</h2>
                    <ul class="map-cols">
                        @foreach ($brands as $vBrand)
                            <li><a href="{{ route('brand.show', $vBrand->slug) }}">{{ $vBrand->name }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>
</x-store-layout>
