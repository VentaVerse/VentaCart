<x-store-layout :title="$query ? 'Search: ' . $query : 'All products'">
    @include('partials.crumbs', ['vCrumbs' => [[$query ? 'Search' : 'All products', null]]])

    <section class="cat-hero">
        <div class="wrap">
            <h1>@if ($query)Results for &ldquo;{{ $query }}&rdquo;@else All products @endif</h1>
        </div>
    </section>

    @include('partials.listing', [
        'vKeep' => $query ? ['q' => $query] : [],
        'vSortOptions' => ['relevance' => 'Relevance'] + \App\Support\ProductListing::sorts(),
    ])
</x-store-layout>
