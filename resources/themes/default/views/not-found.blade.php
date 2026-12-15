<x-store-layout title="Page not found">
    @php view()->share('robotsMeta', 'noindex'); @endphp
    <div class="wrap narrow">
        <div class="empty lost">
            <p class="lost-code" aria-hidden="true">404</p>
            <h1>We could not find that page</h1>
            <p>It may have moved, or the address may have a typo. Try a search, or start again from the home page.</p>
            <form class="search lost-search" action="{{ route('search.results') }}" method="get" role="search">
                <svg class="i" aria-hidden="true"><use href="#i-search"/></svg>
                <label class="sr" for="q-lost">Search products</label>
                <input id="q-lost" name="q" type="search" placeholder="Search products" maxlength="120">
            </form>
            <a class="btn btn-primary" href="{{ route('home') }}">Go to the home page <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
        </div>
    </div>
</x-store-layout>
