{{-- Breadcrumbs: $vCrumbs is a list of [label, url|null]; the last one is the page itself. --}}
<div class="wrap crumbs-wrap">
    <nav class="crumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="{{ route('home') }}">Home</a></li>
            @foreach ($vCrumbs as [$vLabel, $vUrl])
                @if ($loop->last || ! $vUrl)
                    <li aria-current="page">{{ $vLabel }}</li>
                @else
                    <li><a href="{{ $vUrl }}">{{ $vLabel }}</a></li>
                @endif
            @endforeach
        </ol>
    </nav>
</div>
