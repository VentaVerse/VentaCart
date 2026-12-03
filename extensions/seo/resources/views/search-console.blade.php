{{-- Search Console: Google's top queries and top pages over the last 28 days, with clicks,
     impressions, click rate and average position. The figures are kept for an hour; Refresh
     fetches them again. Google's data lags by two to three days, so the newest days are always
     incomplete. Before it is connected the page points to the engine settings. --}}
@php
    $line = 'Google\'s figures for the last 28 days. The newest two or three days are incomplete.';
    if ($gscConfigured) {
        $line = $fetchedAt ? 'Fetched '.$fetchedAt->diffForHumans().'. The newest two or three days are incomplete.' : 'Not fetched yet.';
    }
@endphp
<x-seo::space title="Search Console" active="search-console" :line="$line">
    @if ($gscConfigured)
        <x-slot:actions>
            <x-ui.button :href="route('admin.extensions.seo.search-console', ['refresh' => 1])">Refresh</x-ui.button>
        </x-slot:actions>
    @endif

    <div class="set-wide">
        @if (! $gscConfigured)
            <section class="sheet" aria-label="Search Console">
                <x-ui.empty icon="search" title="Search Console is not connected" line="Add the site address and the service account credentials to see real query performance here.">
                    <x-ui.button :href="route('admin.extensions.seo.settings')">Engine settings</x-ui.button>
                </x-ui.empty>
            </section>
        @else
            @foreach ([['Top queries', $queries, 'query', 'Query'], ['Top pages', $pages, 'page', 'Page']] as [$caption, $rows, $field, $colLabel])
                <h2 class="mk-subhead">{{ $caption }}</h2>
                @if (count($rows) > 0)
                    <x-ui.table :caption="$caption" phone="cards" class="table-marketing">
                        <x-slot:head>
                            <tr>
                                <th>{{ $colLabel }}</th>
                                <th class="num">Clicks</th>
                                <th class="num">Impressions</th>
                                <th class="num">Click rate</th>
                                <th class="num">Average position</th>
                            </tr>
                        </x-slot:head>
                        @foreach ($rows as $row)
                            @php
                                $ctr = (float) ($row['ctr'] ?? 0) * 100;
                                $position = (float) ($row['position'] ?? 0);
                                $ctrState = $ctr < 2 ? 'bad' : ($ctr <= 5 ? 'warn' : 'good');
                                $positionState = $position < 10 ? 'good' : ($position <= 20 ? 'warn' : 'bad');
                            @endphp
                            <tr>
                                <td class="is-wide" data-label="{{ $colLabel }}"><span @class(['mk-wrap', 'mono' => $field === 'page']) title="{{ $row[$field] ?? '' }}">{{ \Illuminate\Support\Str::limit((string) ($row[$field] ?? ''), 80) }}</span></td>
                                <td class="num" data-label="Clicks"><span class="mono">{{ number_format($row['clicks'] ?? 0) }}</span></td>
                                <td class="num" data-label="Impressions"><span class="mono">{{ number_format($row['impressions'] ?? 0) }}</span></td>
                                <td class="num" data-label="Click rate"><span class="mono mk-tone mk-tone--{{ $ctrState }}">{{ number_format($ctr, 1) }}%</span></td>
                                <td class="num" data-label="Average position"><span class="mono mk-tone mk-tone--{{ $positionState }}">{{ number_format($position, 1) }}</span></td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @else
                    <section class="sheet" aria-label="{{ $caption }}">
                        <x-ui.empty icon="chart" title="No figures yet" line="Google has nothing for this period." />
                    </section>
                @endif
            @endforeach
        @endif
    </div>
</x-seo::space>
