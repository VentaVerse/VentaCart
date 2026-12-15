{{-- Search with product suggestions as the shopper types. --}}
<form class="search" action="{{ route('search.results') }}" method="get" role="search" data-search>
    <svg class="i" aria-hidden="true"><use href="#i-search"/></svg>
    <label class="sr" for="{{ $vSearchId }}">Search products</label>
    <input id="{{ $vSearchId }}" name="q" type="search" value="{{ request()->routeIs('search.results') && is_string(request('q')) ? request('q') : '' }}" placeholder="Search products" autocomplete="off" maxlength="120" aria-autocomplete="list" aria-controls="{{ $vSearchId }}-list" aria-expanded="false">
    <div class="suggest" id="{{ $vSearchId }}-list" role="listbox" aria-label="Suggestions" hidden></div>
</form>
