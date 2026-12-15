{{-- A page an extension draws itself, inside the store's header and footer. Sections: title, content. Optional $trail. --}}
<x-store-layout :title="trim($__env->yieldContent('title'))">
    @php
        $vCrumbs = collect($trail ?? [])->map(fn ($t) => [(string) ($t['label'] ?? ''), \App\Support\SafeInput::link((string) ($t['url'] ?? '')) ?: null])->all();
        $vCrumbs[] = [trim($__env->yieldContent('title')), null];
    @endphp
    @include('partials.crumbs', ['vCrumbs' => $vCrumbs])
    <div class="wrap ext-page">
        <header class="page-head"><h1>@yield('title')</h1></header>
        @yield('content')
    </div>
</x-store-layout>
