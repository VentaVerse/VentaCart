{{-- An extension's account page, with the account menu beside it. Sections: title, content. Optional $trail. --}}
<x-store-layout :title="trim($__env->yieldContent('title'))">
    @php
        $vCrumbs = [['Your account', route('account.dashboard')]];
        foreach ($trail ?? [] as $vT) {
            $vCrumbs[] = [(string) ($vT['label'] ?? ''), \App\Support\SafeInput::link((string) ($vT['url'] ?? '')) ?: null];
        }
        $vCrumbs[] = [trim($__env->yieldContent('title')), null];
    @endphp
    @include('partials.crumbs', ['vCrumbs' => $vCrumbs])
    <div class="container-store py-8">
        <h1 class="section-title">@yield('title')</h1>
        <div class="account-layout">
            @include('account.partials.sidebar')
            <div class="ext-page min-w-0">
                @yield('content')
            </div>
        </div>
    </div>
</x-store-layout>
