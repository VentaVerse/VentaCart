{{-- The home page: the sections the store lists under Storefront > Home page, top to bottom. --}}
@php
    $vSections = class_exists(\App\Support\HomePage::class) ? \App\Support\HomePage::sections() : [];
    $badgeService = app(\App\Services\BadgeService::class);
@endphp
<x-store-layout>
    @forelse ($vSections as $vSection)
        @includeIf('home.' . $vSection['type'], ['section' => $vSection, 'badgeService' => $badgeService])
    @empty
        <section class="wrap home-empty">
            <div class="empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-home"/></svg></span>
                <h1 class="sr">{{ \App\Support\StoreIdentity::name() }}</h1>
                <h2>Welcome to {{ \App\Support\StoreIdentity::name() }}</h2>
                <p>Browse the store menu, or search for what you are looking for.</p>
            </div>
        </section>
    @endforelse
</x-store-layout>
