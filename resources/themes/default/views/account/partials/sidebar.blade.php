{{--
    The account menu: core's pages, then the links extensions add. On a phone
    it folds behind the section the customer is in, so the page's own content
    is the first screen.
--}}
@php
    $vLinks = [
        ['url' => route('account.dashboard'), 'label' => 'Overview', 'icon' => 'home', 'current' => request()->routeIs('account.dashboard')],
        ['url' => route('account.orders'), 'label' => 'Orders', 'icon' => 'package', 'current' => request()->routeIs('account.orders*')],
        ['url' => route('account.addresses'), 'label' => 'Addresses', 'icon' => 'pin', 'current' => request()->routeIs('account.addresses*')],
        ['url' => route('account.profile'), 'label' => 'Profile and password', 'icon' => 'user', 'current' => request()->routeIs('account.profile')],
        ['url' => route('wishlist.index'), 'label' => 'Wishlist', 'icon' => 'heart', 'current' => false],
    ];
    foreach (\App\Support\AccountMenu::links() as $vExtra) {
        $vLinks[] = ['url' => $vExtra['url'], 'label' => $vExtra['label'], 'icon' => 'arrow', 'current' => $vExtra['current']];
    }
    $vCurrent = collect($vLinks)->firstWhere('current', true)['label'] ?? 'Your account';
@endphp
<div class="account-sidebar" x-data="{ open: false }">
    <div class="account-sidebar-user">
        <div>
            <div class="text-xs text-[var(--color-text-muted)]">Signed in as</div>
            <div class="text-[var(--color-text-heading)] text-sm font-semibold mt-1">{{ auth('customer')->user()->full_name }}</div>
        </div>
        <button type="button" class="account-sidebar-toggle" :aria-expanded="open" aria-controls="account-nav" @click="open = !open">
            <span>{{ $vCurrent }}</span>
            <svg class="i" :class="open && 'rotate-180'" aria-hidden="true"><use href="#i-down"/></svg>
        </button>
    </div>
    <nav id="account-nav" class="account-sidebar-nav" :class="{ 'is-open': open }" aria-label="Your account">
        @foreach ($vLinks as $vLink)
            <a href="{{ $vLink['url'] }}" class="{{ $vLink['current'] ? 'active' : '' }}" @if ($vLink['current']) aria-current="page" @endif>
                <svg class="i" aria-hidden="true"><use href="#i-{{ $vLink['icon'] }}"/></svg>
                {{ $vLink['label'] }}
            </a>
        @endforeach
        <form method="post" action="{{ route('customer.logout') }}">
            @csrf
            <button type="submit" class="logout-link"><svg class="i" aria-hidden="true"><use href="#i-logout"/></svg> Sign out</button>
        </form>
    </nav>
</div>
