{{-- Page links under a listing. --}}
@if ($paginator->hasPages())
    <nav class="pager" aria-label="Pages">
        @if ($paginator->onFirstPage())
            <span class="pg-btn is-off" aria-disabled="true"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg><span>Previous</span></span>
        @else
            <a class="pg-btn" href="{{ $paginator->previousPageUrl() }}" rel="prev"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg><span>Previous</span></a>
        @endif
        <ol>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="gap">&hellip;</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
        </ol>
        @if ($paginator->hasMorePages())
            <a class="pg-btn" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Next</span><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></a>
        @else
            <span class="pg-btn is-off" aria-disabled="true"><span>Next</span><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></span>
        @endif
    </nav>
@endif
