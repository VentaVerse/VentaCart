{{-- Footer: the store's name and contact details, the shop menu, the footer pages. --}}
@php
    $vEmail = \App\Support\StoreIdentity::email();
    $vPhone = \App\Support\StoreIdentity::phone();
    $vAddress = \App\Support\StoreIdentity::address();
    $vLinks = $footerLinks ?? [];
@endphp
<footer class="ftr">
    <div class="wrap ftr-cols">
        <div class="ftr-brand">
            @if ($vLogo = \App\Support\StoreIdentity::logoUrl())
                <a class="logo ftr-logo-plate" href="{{ route('home') }}" aria-label="{{ $siteName }} home"><img src="{{ $vLogo }}" alt="{{ $siteName }}"></a>
            @else
                <a class="logo" href="{{ route('home') }}" aria-label="{{ $siteName }} home">
                    <span class="logo-mark" aria-hidden="true">{{ \App\Support\StoreIdentity::initial() }}</span>
                    <span class="logo-name">{{ $siteName }}</span>
                </a>
            @endif
            @if ($vEmail || $vPhone || $vAddress)
                <ul class="contact">
                    @if ($vAddress)<li><svg class="i" aria-hidden="true"><use href="#i-pin"/></svg><span>{{ $vAddress }}</span></li>@endif
                    @if ($vPhone)<li><svg class="i" aria-hidden="true"><use href="#i-phone"/></svg><a href="tel:{{ preg_replace('/[^0-9+]/', '', $vPhone) }}">{{ $vPhone }}</a></li>@endif
                    @if ($vEmail)<li><svg class="i" aria-hidden="true"><use href="#i-mail"/></svg><a href="mailto:{{ $vEmail }}">{{ $vEmail }}</a></li>@endif
                </ul>
            @endif
        </div>
        @if (! empty($navTree))
            <div>
                <h3>Shop</h3>
                <ul>
                    @foreach (array_slice($navTree, 0, 8) as $vNode)
                        @if (($vUrl = \App\Support\SafeInput::link((string) ($vNode['url'] ?? ''))) !== '')
                            <li><a href="{{ $vUrl }}">{{ $vNode['label'] }}</a></li>
                        @endif
                    @endforeach
                </ul>
            </div>
        @endif
        <div>
            <h3>Help</h3>
            <ul>
                @foreach ($vLinks as $vLink)
                    @if (($vUrl = \App\Support\SafeInput::link((string) ($vLink['url'] ?? ''))) !== '')
                        <li><a href="{{ $vUrl }}">{{ $vLink['label'] }}</a></li>
                    @endif
                @endforeach
                <li><a href="{{ route('contact') }}">Contact us</a></li>
                <li><a href="{{ auth('customer')->check() ? route('account.orders') : route('customer.login') }}">Your orders</a></li>
            </ul>
        </div>
    </div>
    <div class="wrap ftr-base">
        <p>&copy; {{ date('Y') }} {{ $siteName }}</p>
        <a href="{{ route('sitemap') }}">Sitemap</a>
    </div>
</footer>
