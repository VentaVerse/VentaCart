{{-- API: the keys other programs call the store's API with, and the log of their calls, in two
     tabs (the open one is in the address, ?tab=).

     Keys: the keys with what each may reach, Delete in each row's menu behind the kit's confirm,
     then the New key form. A key just made shows once, in a banner with Copy, since only a
     fingerprint is stored. The areas read Catalog, Orders, Fulfillment and Reviews on screen;
     the stored ability for Catalog stays `catalogue`, as API keys already carry it.

     Log: the Log API calls switch, then every logged call with a search and the method and status
     filters, the pager, and Delete all logs behind the kit's confirm. --}}
@php
    $tz = config('app.timezone', 'UTC');
    $tabs = ['keys' => 'Keys', 'log' => 'Log'];
    $open = array_key_exists((string) request('tab'), $tabs) ? (string) request('tab') : 'keys';
    $areaLabel = fn (string $area) => ['catalogue' => 'Catalog'][$area] ?? ucfirst($area);
    $logEnabled = ($settings['api']['api_sync_log_enabled'] ?? '1') === '1';
    $newKey = session('new_api_key');
    $error = session('error');

    $logUrl = route('admin.settings.section', ['section' => 'api', 'tab' => 'log']);
    $filtered = request()->filled('method') || request()->filled('status') || request()->filled('search');
    $total = $logs->total();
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
<x-admin.settings-shell active="api" line="The keys other programs call this store with, and what each call did.">
    @if (is_string($newKey) || (is_string($error) && $error !== ''))
        <x-slot:banners>
            @if (is_string($error) && $error !== '')
                <x-ui.banner state="bad" data-refusal><strong>{{ $error }}</strong></x-ui.banner>
            @endif
            @if (is_string($newKey) && $newKey !== '')
                <x-ui.banner state="good" data-new-key>
                    <strong>Key created: {{ session('new_api_key_label') }}.</strong> Copy it now. Only a fingerprint is kept, so it cannot be shown again.
                    <div class="set-test__line api-key" x-data="{ copied: false, async copy() { if (! await window.vCopy($refs.key.value)) return; this.copied = true; setTimeout(() => this.copied = false, 2000); } }">
                        <input class="input mono" type="text" x-ref="key" readonly value="{{ $newKey }}" aria-label="New API key" onclick="this.select()">
                        <x-ui.button size="row" x-on:click="copy()"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-ui.button>
                    </div>
                </x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div class="tabs" role="tablist" aria-label="API sections" data-tabs="tab">
        @foreach ($tabs as $key => $label)
            <button type="button" class="tab" role="tab" id="api-tab-{{ $key }}" aria-controls="api-panel-{{ $key }}" data-tab="{{ $key }}"
                aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}">{{ $label }}@if ($key === 'keys') <span class="badge badge--count">{{ $keys->count() }}</span>@endif</button>
        @endforeach
    </div>

    <div role="tabpanel" id="api-panel-keys" aria-labelledby="api-tab-keys" class="stack" @if ($open !== 'keys') hidden @endif>
        <x-ui.settings-sheet title="Keys">
            @if ($keys->isEmpty())
                <x-ui.empty icon="key" title="No keys yet" line="Nothing can call the API until a key is created below." />
            @else
                <div class="tscroll">
                    <table class="table table--phone-columns">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th class="hide-phone">Key</th>
                                <th>Permissions</th>
                                <th class="col-date">Last used</th>
                                <th class="col-menu"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($keys as $key)
                                @php
                                    $granted = [];
                                    foreach ($areas as $area) {
                                        $keyModes = $key->abilities[$area] ?? [];
                                        if ($keyModes) {
                                            $granted[] = $areaLabel($area).' '.implode(' and ', $keyModes);
                                        }
                                    }
                                @endphp
                                <tr data-api-key="{{ $key->id }}">
                                    <td>{{ $key->label }}</td>
                                    <td class="hide-phone"><span class="mono note">{{ $key->prefix }}&hellip;</span></td>
                                    <td>{{ implode(', ', $granted) }}</td>
                                    {{-- A key nobody has used is one it is safe to delete. --}}
                                    <td class="col-date">@if ($key->last_used_at){{ $key->last_used_at->diffForHumans() }}@else<span class="note">Never</span>@endif</td>
                                    <td class="col-menu">
                                        <x-ui.row-menu :label="'Actions for '.$key->label" :id="'api-key-menu-'.$key->id">
                                            <form method="POST" action="{{ route('admin.settings.api-keys.destroy', $key) }}">
                                                @csrf
                                                @method('DELETE')
                                                <x-ui.menu-item icon="trash" type="submit" danger
                                                    :data-confirm="'Delete '.$key->label.'?'"
                                                    :data-confirm-text="'Anything using '.$key->label.' stops working at once. This cannot be undone.'"
                                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                                            </form>
                                        </x-ui.row-menu>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.settings-sheet>

        <x-ui.form id="api-key-form" mode="beside" :action="route('admin.settings.api-keys.store')" save-label="Create key" autocomplete="off">
            <x-ui.settings-sheet title="New key">
                <x-ui.input name="label" label="Name" required maxlength="60" placeholder="ERP, reporting, warehouse app" />
                <div class="set-sheet__pad">
                    <div class="api-areas">
                        @foreach ($areas as $area)
                            <fieldset class="api-area">
                                <legend class="label">{{ $areaLabel($area) }}</legend>
                                @foreach ($modes as $mode)
                                    <x-ui.checkbox :name="'abilities['.$area.'][]'" :value="$mode" :label="ucfirst($mode)" />
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                </div>
            </x-ui.settings-sheet>
        </x-ui.form>
    </div>

    <div role="tabpanel" id="api-panel-log" aria-labelledby="api-tab-log" class="stack" @if ($open !== 'log') hidden @endif>
        <x-ui.form id="api-log-form" mode="beside" save-variant="secondary" :action="route('admin.settings.update')" autocomplete="off">
            <input type="hidden" name="_redirect" value="{{ $logUrl }}">
            <x-ui.settings-sheet title="Logging">
                <x-ui.switch name="groups[api][api_sync_log_enabled]" label="Log API calls" :checked="$logEnabled" />
            </x-ui.settings-sheet>
        </x-ui.form>

        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ route('admin.settings.section', 'api') }}" role="search" aria-label="API log">
                <input type="hidden" name="tab" value="log">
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
                <x-ui.button variant="ghost" class="ltools__clear" :href="$logUrl">Clear filters</x-ui.button>
            @endif
            @if ($total > 0 || $filtered)
                <form method="POST" action="{{ route('admin.settings.api-log.destroy-all') }}" @class(['ltools__clear' => ! ($filtered && $total > 0)])>
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="danger" icon="trash"
                        data-confirm="Delete all API logs?"
                        data-confirm-text="Every logged call goes, whatever the filters show. This cannot be undone."
                        data-confirm-label="Delete all">Delete all logs</x-ui.button>
                </form>
            @endif
        </div>

        @if ($total === 0)
            <section class="sheet" aria-label="API log">
                @if ($filtered)
                    <x-ui.empty icon="search" title="No calls match these filters">
                        <x-ui.button :href="$logUrl">Clear filters</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="log" title="No calls logged yet" line="Every call made to this store's API is listed here while Log API calls is on." />
                @endif
            </section>
        @else
            <section class="sheet sheet--table">
                <div class="tscroll">
                    <table class="table table--rows table--phone-columns api-log">
                        <caption class="sr-only">API log</caption>
                        <thead>
                            <tr>
                                <th class="set-when">When</th>
                                <th>Call</th>
                                <th class="hide-phone">SKU</th>
                                <th class="num hide-phone">Time</th>
                                <th class="col-status">Result</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr data-log="{{ $log->id }}">
                                    <td class="set-when">
                                        <span class="mono" title="{{ $log->created_at?->timezone($tz)->format('M j, Y H:i:s') }}">{{ $log->created_at?->timezone($tz)->format('M j, H:i') }}</span>
                                        @if ($log->ip_address)
                                            <span class="rowsub mono hide-phone">{{ $log->ip_address }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="api-log__call">
                                            <x-ui.badge :state="$methodTone((string) $log->method)">{{ $log->method }}</x-ui.badge>
                                            <span class="mono api-log__endpoint">{{ $log->endpoint }}</span>
                                        </span>
                                        @if ($log->sku)
                                            <span class="rowsub phone-only">SKU <span class="mono">{{ $log->sku }}</span></span>
                                        @endif
                                    </td>
                                    <td class="hide-phone"><span class="mono">{{ $log->sku ?: '' }}</span></td>
                                    <td class="num hide-phone"><span class="mono">{{ $log->response_time_ms }} ms</span></td>
                                    <td class="col-status"><x-ui.badge :state="$statusTone((int) $log->status_code)">{{ $log->status_code }}</x-ui.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <x-ui.pager :paginator="$logs" :default="50" param="per" />
        @endif
    </div>
</x-admin.settings-shell>
