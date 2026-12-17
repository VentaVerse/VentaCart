{{-- Header: logo, the store menu, search, currency, account, wishlist and cart. --}}
@php
    $vCustomer = auth('customer')->check();
    $vNav = $navTree ?? [];
@endphp
<header class="hdr" data-hdr>
    <div class="wrap hdr-row">
        <button class="burger" type="button" aria-label="Menu" aria-controls="menu" aria-expanded="false" data-open-menu>
            <svg class="i" aria-hidden="true"><use href="#i-menu"/></svg>
        </button>

        @include('partials.logo')

        @if ($vNav)
            <nav class="nav" aria-label="Store menu">
                <ul>
                    @foreach ($vNav as $vNode)
                        @php
                            $vUrl = \App\Support\SafeInput::link((string) ($vNode['url'] ?? '')) ?: '#';
                            $vDrop = $vNode['dropdown'] ?? null;
                            $vColumns = $vDrop['columns'] ?? [];
                            $vBrands = $vDrop['brands'] ?? [];
                            $vHasDrop = $vColumns !== [] || $vBrands !== [];
                            $vFeature = $vDrop['banner']['image'] ?? ($vNode['image'] ?? null);
                            $vFeatureUrl = $vFeature ? \App\Support\Images\ImageCache::widthUrl($vFeature, 480) : null;
                        @endphp
                        <li class="nav-item">
                            <a class="nav-link" href="{{ $vUrl }}" @if (! empty($vNode['new_tab'])) target="_blank" rel="noopener" @endif @if ($vHasDrop) aria-haspopup="true" @endif>
                                {{ $vNode['label'] }}
                                @if ($vHasDrop)<svg class="i nav-caret" aria-hidden="true"><use href="#i-down"/></svg>@endif
                            </a>
                            @if ($vHasDrop)
                                <div class="mega" role="region" aria-label="{{ $vNode['label'] }}">
                                    <div class="mega-in @if (! $vFeatureUrl) no-feature @endif">
                                        <div>
                                            <a class="mega-all" href="{{ $vUrl }}">{{ $vDrop['all_label'] ?? ('All ' . $vNode['label']) }} <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
                                            <div class="mega-cols">
                                                @foreach ($vColumns as $vCol)
                                                    <div class="mega-col">
                                                        <a href="{{ $vCol['url'] }}">{{ $vCol['name'] }}</a>
                                                        @if (! empty($vCol['children']))
                                                            <ul>
                                                                @foreach (array_slice($vCol['children'], 0, 6) as $vChild)
                                                                    <li><a href="{{ $vChild['url'] }}">{{ $vChild['name'] }}</a></li>
                                                                @endforeach
                                                            </ul>
                                                        @endif
                                                    </div>
                                                @endforeach
                                                @foreach ($vBrands as $vBrand)
                                                    <div class="mega-col"><a href="{{ $vBrand['url'] }}">{{ $vBrand['name'] }}</a></div>
                                                @endforeach
                                            </div>
                                        </div>
                                        @if ($vFeatureUrl)
                                            <a class="mega-feature" href="{{ $vDrop['banner']['url'] ?? $vUrl }}" tabindex="-1">
                                                <img src="{{ $vFeatureUrl }}" alt="" loading="lazy">
                                                <span>Shop {{ $vNode['label'] }}</span>
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif

        @include('partials.search', ['vSearchId' => 'q'])

        <div class="actions">
            @include('partials.currency', ['vCompact' => true])
            <a class="act act-account" href="{{ $vCustomer ? route('account.dashboard') : route('customer.login') }}" aria-label="{{ $vCustomer ? 'Your account' : 'Sign in' }}">
                <svg class="i" aria-hidden="true"><use href="#i-user"/></svg>
            </a>
            <a class="act act-wish" href="{{ route('wishlist.index') }}" aria-label="Wishlist">
                <svg class="i" aria-hidden="true"><use href="#i-heart"/></svg>
                <span class="count" data-wish-count @if (($wishlistCount ?? 0) < 1) hidden @endif>{{ $wishlistCount ?? 0 }}</span>
            </a>
            <a class="act act-cart" href="{{ route('cart.index') }}" aria-label="Cart" data-cart-icon @if ($vCartPanel ?? false) aria-haspopup="dialog" aria-controls="cart-panel" @endif>
                <svg class="i" aria-hidden="true"><use href="#i-bag"/></svg>
                <span class="count" data-cart-count @if (($cartCount ?? 0) < 1) hidden @endif>{{ $cartCount ?? 0 }}</span>
            </a>
            <div class="cart-pop" role="region" aria-labelledby="cart-pop-title" data-cart-pop hidden>
                <svg class="i" aria-hidden="true"><use href="#i-alert"/></svg>
                <p><b id="cart-pop-title" data-cart-pop-title></b><span data-cart-pop-text></span></p>
                <button class="icon-btn" type="button" aria-label="Close" data-cart-pop-close><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
            </div>
            <p class="sr" role="alert" data-cart-alert></p>
        </div>
    </div>
    <div class="wrap hdr-search-m">
        @include('partials.search', ['vSearchId' => 'q-m'])
    </div>
</header>
