{{-- The pager under the queue and the Returns list, from a length-aware paginator: the range
     shown, the pages around this one with both ends always reachable, then Previous and Next.
     Each address is echoed once, the one escape a browser undoes. Nothing renders for an empty
     list. --}}
@if ($paginator->total() > 0)
    @php
        $lastPage = $paginator->lastPage();
        $thisPage = $paginator->currentPage();
        $pageWindow = collect(range(max(1, $thisPage - 1), min($lastPage, $thisPage + 1)))
            ->prepend(1)->push($lastPage)->unique()->sort()->values();
        $previousPage = 0;
    @endphp
    <nav class="fq-pager" aria-label="Pages">
        <span class="mono">{{ number_format($paginator->firstItem() ?? 0) }} to {{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }}</span>
        <span class="fq-pager__steps">
            @if ($lastPage > 1)
                <span class="fq-pager__pages">
                    @foreach ($pageWindow as $pageNumber)
                        @if ($previousPage && $pageNumber > $previousPage + 1)
                            <span class="fq-pager__gap" aria-hidden="true">&hellip;</span>
                        @endif
                        @if ($pageNumber === $thisPage)
                            <span class="fq-pager__n is-on" aria-current="page">{{ $pageNumber }}</span>
                        @else
                            <a href="{{ $paginator->url($pageNumber) }}" class="fq-pager__n" aria-label="Page {{ $pageNumber }}">{{ $pageNumber }}</a>
                        @endif
                        @php $previousPage = $pageNumber; @endphp
                    @endforeach
                </span>
            @endif
            @if ($paginator->previousPageUrl())
                <a href="{{ $paginator->previousPageUrl() }}" class="btn btn--secondary btn--row" rel="prev">Previous</a>
            @else
                <span class="btn btn--secondary btn--row" aria-disabled="true">Previous</span>
            @endif
            @if ($paginator->nextPageUrl())
                <a href="{{ $paginator->nextPageUrl() }}" class="btn btn--secondary btn--row" rel="next">Next</a>
            @else
                <span class="btn btn--secondary btn--row" aria-disabled="true">Next</span>
            @endif
        </span>
    </nav>
@endif
