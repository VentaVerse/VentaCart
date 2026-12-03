{{-- The full ERP sync log, a page of Logs in the settings pane under a link back to it: a search
     and the method and status filters, then each call with its method and endpoint (and the SKU
     it was about), its status, how long it took, and when and from where it came, then the
     pager. Delete all logs asks first through the kit's confirm. --}}
@php
    $list = route('admin.api-sync-logs.index');
    $filtered = request()->hasAny(['method', 'status', 'search']) && (request()->filled('method') || request()->filled('status') || request()->filled('search'));
    $total = $logs->total();
    $line = $filtered ? null : match ($total) { 0 => 'Every call the ERP makes to this store.', 1 => '1 call logged.', default => number_format($total).' calls logged.' };
    $methodTone = fn (string $method) => match ($method) {
        'GET' => 'good', 'POST' => 'info', 'PUT' => 'warn', 'DELETE' => 'bad', default => 'neutral',
    };
    $statusTone = fn (int $code) => match (true) {
        $code >= 500 => 'bad',
        $code >= 400 => 'warn',
        $code >= 200 && $code < 300 => 'good',
        default => 'neutral',
    };
@endphp
<x-admin.settings-shell title="ERP sync log" active="logs" heading="ERP sync log" :line="$line" :back="['Logs', route('admin.settings.section', 'logs')]">
    @if ($total > 0 || $filtered)
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.api-sync-logs.destroy-all') }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="danger" icon="trash"
                    data-confirm="Delete all ERP sync logs?"
                    data-confirm-text="Every logged call goes, whatever the filters show. This cannot be undone."
                    data-confirm-label="Delete all">Delete all logs</x-ui.button>
            </form>
        </x-slot:actions>
    @endif

    <div class="ltools">
        <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="ERP sync log">
            <x-ui.page-size-kept :default="50" param="per" />
            <label class="lsearch">
                <span class="sr-only">Search logs</span>
                <x-ui.icon name="search" />
                <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Endpoint or SKU" maxlength="200">
            </label>
            <label class="lfilter">
                <span class="sr-only">Method</span>
                <select class="select" name="method">
                    <option value="">Every method</option>
                    @foreach (['GET', 'POST', 'PUT', 'DELETE'] as $m)
                        <option value="{{ $m }}" @selected(request('method') === $m)>{{ $m }}</option>
                    @endforeach
                </select>
            </label>
            <label class="lfilter">
                <span class="sr-only">Status</span>
                <select class="select" name="status">
                    <option value="">Every status</option>
                    @foreach ([200, 201, 401, 404, 422, 500] as $s)
                        <option value="{{ $s }}" @selected((string) request('status') === (string) $s)>{{ $s }}</option>
                    @endforeach
                </select>
            </label>
            <x-ui.button type="submit">Filter</x-ui.button>
        </form>
        @if ($filtered && $total > 0)
            <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
        @endif
    </div>

    @if ($total === 0)
        <section class="sheet" aria-label="ERP sync log">
            @if ($filtered)
                <x-ui.empty icon="search" title="No calls match these filters" line="Try another endpoint, method or status.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="log" title="No calls logged yet" line="Calls the ERP makes to this store's API are listed here." />
            @endif
        </section>
    @else
        <x-ui.table caption="ERP sync log" class="sync-log">
            <x-slot:head>
                <tr>
                    <th>Call</th>
                    <th class="col-status">Status</th>
                    <th class="num hide-phone">Time</th>
                    <th class="hide-phone">When</th>
                </tr>
            </x-slot:head>
            @foreach ($logs as $log)
                <tr data-log="{{ $log->id }}">
                    <td>
                        <span class="sync-log__call">
                            <x-ui.badge :state="$methodTone((string) $log->method)">{{ $log->method }}</x-ui.badge>
                            <span class="mono sync-log__endpoint">{{ $log->endpoint }}</span>
                        </span>
                        @if ($log->sku)
                            <span class="rowsub">SKU <span class="mono">{{ $log->sku }}</span></span>
                        @endif
                        <span class="rowsub mono phone-only">{{ $log->created_at?->format('M d, Y H:i:s') }}, {{ $log->response_time_ms }}ms</span>
                    </td>
                    <td class="col-status"><x-ui.badge :state="$statusTone((int) $log->status_code)">{{ $log->status_code }}</x-ui.badge></td>
                    <td class="num hide-phone"><span class="mono">{{ $log->response_time_ms }}ms</span></td>
                    <td class="hide-phone">
                        <span class="mono">{{ $log->created_at?->format('M d, Y H:i:s') }}</span>
                        <span class="rowsub mono">{{ $log->ip_address }}</span>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$logs" :default="50" param="per" />
    @endif
</x-admin.settings-shell>
