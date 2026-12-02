{{-- What is waiting and is not about today, in the dashboard's side: each line a count with the
     screen that resolves it, and, when one cheap read can name it, the newest thing behind the
     count. It reads $standingLines from the dashboard. --}}
<section class="sheet card" aria-labelledby="dash-standing-title">
    <div class="sheet__head"><h2 class="sheet__title" id="dash-standing-title">Outstanding</h2></div>
    <div class="kvs kvs--links">
        @foreach ($standingLines as $line)
            <a class="kv" href="{{ $line['url'] }}">
                <span>{{ $line['label'] }}@if (filled($line['detail'] ?? null))<small>{{ $line['detail'] }}</small>@endif</span>
                <span @class(['mono', 'ink-3' => (int) $line['count'] === 0])>{{ number_format((int) $line['count']) }}</span>
            </a>
        @endforeach
    </div>
</section>
