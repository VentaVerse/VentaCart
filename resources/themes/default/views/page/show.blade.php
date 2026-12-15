<x-store-layout :title="$page->meta_title ?: $page->title" :meta-description="$page->meta_description">
    @include('partials.crumbs', ['vCrumbs' => [[$page->title, null]]])

    <article class="wrap article">
        <header class="page-head"><h1>{{ $page->title }}</h1></header>
        <div class="prose">{!! $page->body !!}</div>
    </article>
</x-store-layout>
