{{-- The store's logo, or its initial and name while it has none. --}}
<a class="logo" href="{{ route('home') }}" aria-label="{{ $siteName }} home">
    @if ($vLogo = \App\Support\StoreIdentity::logoUrl())
        <img src="{{ $vLogo }}" alt="{{ $siteName }}">
    @else
        <span class="logo-mark" aria-hidden="true">{{ \App\Support\StoreIdentity::initial() }}</span>
        <span class="logo-name">{{ $siteName }}</span>
    @endif
</a>
