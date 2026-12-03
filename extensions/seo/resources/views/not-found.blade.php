{{-- 404s: the addresses visitors and crawlers asked for that do not exist. Two figures (missing
     addresses and their hits), then the log sorted by most hits, most recent or first seen, with a
     filter by path. Each row offers Redirect (the redirect form, filled with the path) and, in its
     menu, Remove behind the kit's confirm. Clearing entries older than 30 days is in the header,
     behind a confirm too. --}}
@php
    $sorts = ['hits' => 'Most hits', 'recent' => 'Most recent', 'first' => 'First seen'];
    $sort = array_key_exists($sort, $sorts) ? $sort : 'hits';
    $search = is_string($search) ? $search : '';
    $list = route('admin.extensions.seo.not-found.index', ['sort' => $sort]);
@endphp
<x-seo::space title="404s" active="not-found">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.extensions.seo.not-found.clear') }}">
            @csrf
            <input type="hidden" name="older_than_days" value="30">
            <x-ui.button type="submit"
                data-confirm="Clear entries older than 30 days?"
                data-confirm-text="Every 404 last seen more than 30 days ago is deleted with its hit count. Redirects already made stay."
                data-confirm-label="Clear">Clear entries over 30 days old</x-ui.button>
        </form>
    </x-slot:actions>

    <div class="set-wide">
        <div class="stats">
            <x-ui.stat-tile label="Missing addresses" :value="number_format($totalLogged)" />
            <x-ui.stat-tile label="Hits on them" :value="number_format($totalHits)" />
        </div>

        <div class="ltools mk-gap">
            <nav class="seg" aria-label="Sort">
                @foreach ($sorts as $key => $label)
                    <a class="seg__opt" href="{{ route('admin.extensions.seo.not-found.index', array_filter(['sort' => $key, 'q' => $search])) }}" @if ($sort === $key) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <form class="ltools__search" method="GET" action="{{ route('admin.extensions.seo.not-found.index') }}" role="search" aria-label="404s">
                <input type="hidden" name="sort" value="{{ $sort }}">
                <label class="lsearch">
                    <span class="sr-only">Filter by path</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="q" value="{{ $search }}" placeholder="Path" maxlength="200">
                </label>
            </form>
            @if ($search !== '')
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filter</x-ui.button>
            @endif
        </div>

        @if ($logs->total() === 0)
            <section class="sheet" aria-label="404s">
                @if ($search !== '')
                    <x-ui.empty icon="search" title="No paths match" line="Try another part of the address.">
                        <x-ui.button :href="$list">Clear filter</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="check-circle" title="No 404s logged yet" line="When visitors or crawlers ask for a missing address, it shows up here." />
                @endif
            </section>
        @else
            <x-ui.table caption="404 log" phone="cards" class="table-marketing table-not-found">
                <x-slot:head>
                    <tr>
                        <th>Path</th>
                        <th class="num">Hits</th>
                        <th class="col-date">Last hit</th>
                        <th class="col-date hide-phone">First seen</th>
                        <th class="hide-phone">Came from</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($logs as $log)
                    @php $lid = (int) $log->id; @endphp
                    <tr data-not-found="{{ $lid }}">
                        <td class="is-wide" data-label="Path">
                            <span class="mono mk-wrap">{{ $log->path }}</span>
                            @if ($log->last_query)<span class="rowsub mono mk-wrap">?{{ $log->last_query }}</span>@endif
                        </td>
                        <td class="num" data-label="Hits"><span class="mono">{{ number_format((int) $log->hits) }}</span></td>
                        <td class="col-date" data-label="Last hit"><span title="{{ $log->last_hit_at?->format('Y-m-d H:i') }}">{{ $log->last_hit_at?->diffForHumans() }}</span></td>
                        <td class="col-date hide-phone" data-label="First seen"><span title="{{ $log->first_hit_at?->format('Y-m-d H:i') }}">{{ $log->first_hit_at?->diffForHumans() }}</span></td>
                        <td class="hide-phone" data-label="Came from">
                            @if ($log->last_referer)<span class="mk-wrap mk-ref" title="{{ $log->last_referer }}">{{ \Illuminate\Support\Str::limit($log->last_referer, 60) }}</span>@else<span class="mk-quiet">Unknown</span>@endif
                        </td>
                        <td class="col-menu" data-label="">
                            <div class="mk-rowacts">
                                <x-ui.button size="row" :href="route('admin.extensions.seo.redirects.index', ['source_path' => $log->path])">Redirect</x-ui.button>
                                <x-ui.row-menu :label="'Actions for '.$log->path" :id="'not-found-menu-'.$lid">
                                    <form method="POST" action="{{ route('admin.extensions.seo.not-found.destroy', $log) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            data-confirm="Remove this entry?"
                                            :data-confirm-text="$log->path.' leaves the log with its '.number_format((int) $log->hits).' recorded hits. It comes back if the address is asked for again.'"
                                            data-confirm-label="Remove">Remove</x-ui.menu-item>
                                    </form>
                                </x-ui.row-menu>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$logs" :default="50" param="per" :choices="[100]" />
        @endif
    </div>
</x-seo::space>
