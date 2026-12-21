{{-- API: the keys other programs call the store's API with, the webhooks the store tells about
     order events, and the log of both, in three tabs (the open one is in the address, ?tab=).

     Keys: the keys with what each may reach, Delete in each row's menu behind the kit's confirm,
     then the New key form. A key just made shows once, in a window with Copy, since only a
     fingerprint is stored. The areas read Catalog, Orders, Fulfillment and Reviews on screen;
     the stored ability for Catalog stays `catalogue`, as API keys already carry it.

     Webhooks: each address with its events and state, its menu (Send a test, New secret, Turn
     off or on, Delete), then the New webhook form. A signing secret shows once, in a window with
     Copy, when a webhook is added or given a new one.

     Log: the Log API calls switch, then every logged call and every webhook delivery in one list,
     with a search and the type, method and status filters, the pager, and Delete all logs behind
     the kit's confirm. The switch governs API calls only: deliveries are always recorded, since
     their retries depend on them. --}}
@php
    $tz = config('app.timezone', 'UTC');
    $tabs = ['keys' => 'Keys', 'webhooks' => 'Webhooks', 'log' => 'Log'];
    $open = array_key_exists((string) request('tab'), $tabs) ? (string) request('tab') : 'keys';
    $areaLabel = fn (string $area) => ['catalogue' => 'Catalog'][$area] ?? ucfirst($area);
    $logEnabled = ($settings['api']['api_sync_log_enabled'] ?? '1') === '1';
    $newKey = session('new_api_key');
    $newSecret = session('new_webhook_secret');
    $hookState = [
        'on' => ['On', 'good'],
        'off' => ['Off', 'neutral'],
        'failing' => ['Failing', 'bad'],
    ];
    $error = session('error');

    $logUrl = route('admin.settings.section', ['section' => 'api', 'tab' => 'log']);
    $filtered = request()->filled('type') || request()->filled('method') || request()->filled('status') || request()->filled('search');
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
    $tries = \App\Jobs\SendWebhook::TRIES;
    // A delivery's result: its answer once delivered, else how its tries stand.
    $deliveryResult = fn (object $row) => match ($row->delivery_status) {
        'delivered' => [(string) $row->status_code, 'good'],
        'retrying' => ['Failed, try '.$row->attempt.' of '.$tries, 'warn'],
        'failed' => ['Failed after '.$row->attempt.' tries', 'bad'],
        'stopped' => ['Stopped', 'neutral'],
        default => ['Waiting', 'neutral'],
    };
    $deliveryWords = fn (object $row) => $row->event === 'ping'
        ? 'Test message'
        : 'Order #'.$row->order_id.' '.(\App\Models\Webhook::EVENTS[$row->event] ?? $row->event);
@endphp
<x-admin.settings-shell active="api" line="The keys other programs call this store with, and what each call did.">
    @if (is_string($error) && $error !== '')
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $error }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    {{-- A secret just made opens in a window over the page: it is shown only this once, so it
         must not sit where it can be scrolled past. The wrapper keeps the window clear of the
         pane's width limit on its direct children. --}}
    @php
        $shown = null;
        if (is_string($newKey) && $newKey !== '') {
            $shown = ['Key created: '.session('new_api_key_label'), 'Copy this key into the app that will use it. It is shown only once.', $newKey, 'New API key', 'data-new-key'];
        } elseif (is_string($newSecret) && $newSecret !== '') {
            $shown = [rtrim((string) session('new_webhook_line', 'Webhook added.'), '.'), 'Copy this signing secret into the receiving app. It is shown only once.', $newSecret, 'Signing secret', 'data-new-webhook-secret'];
        }
    @endphp
    @if ($shown !== null)
        <div class="api-secret-window">
            <x-ui.modal id="api-secret" :title="$shown[0]" :open="true" :data-new-key="$shown[4] === 'data-new-key' ? '' : null" :data-new-webhook-secret="$shown[4] === 'data-new-webhook-secret' ? '' : null">
                <div class="stack" x-data="{ copied: false, async copy() { if (! await window.vCopy($refs.secret.value)) return; this.copied = true; setTimeout(() => this.copied = false, 2000); } }">
                    <p>{{ $shown[1] }}</p>
                    <div class="set-test__line">
                        <input class="input mono" type="text" x-ref="secret" readonly value="{{ $shown[2] }}" aria-label="{{ $shown[3] }}" onclick="this.select()">
                        <x-ui.button size="row" x-on:click="copy()"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-ui.button>
                    </div>
                </div>
                <x-slot:foot>
                    <x-ui.button variant="primary" data-close>Done</x-ui.button>
                </x-slot:foot>
            </x-ui.modal>
        </div>
    @endif

    <div class="tabs" role="tablist" aria-label="API sections" data-tabs="tab">
        @foreach ($tabs as $key => $label)
            <button type="button" class="tab" role="tab" id="api-tab-{{ $key }}" aria-controls="api-panel-{{ $key }}" data-tab="{{ $key }}"
                aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}">{{ $label }}</button>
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

    <div role="tabpanel" id="api-panel-webhooks" aria-labelledby="api-tab-webhooks" class="stack" @if ($open !== 'webhooks') hidden @endif>
        <x-ui.settings-sheet title="Webhooks">
            @if ($webhooks->isEmpty())
                <x-ui.empty icon="link" title="No webhooks yet" line="Add the address another app gave you below, and this store tells it the moment an order is placed, changed or deleted." />
            @else
                <div class="tscroll">
                    <table class="table table--phone-columns">
                        <thead>
                            <tr>
                                <th>Address</th>
                                <th class="hide-phone">Events</th>
                                <th class="col-status">Status</th>
                                <th class="col-date hide-phone">Last sent</th>
                                <th class="col-menu"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($webhooks as $webhook)
                                @php
                                    [$stateLabel, $stateTone] = $hookState[$webhook->state()];
                                    $address = $webhook->addressFor(auth()->user());
                                @endphp
                                <tr data-webhook="{{ $webhook->id }}">
                                    <td><span class="mono webhook-url">{{ $address }}</span></td>
                                    <td class="hide-phone">{{ $webhook->eventsLabel() }}</td>
                                    <td class="col-status"><x-ui.badge :state="$stateTone">{{ $stateLabel }}</x-ui.badge></td>
                                    <td class="col-date hide-phone">@if ($webhook->last_sent_at){{ $webhook->last_sent_at->diffForHumans() }}@else<span class="note">Never</span>@endif</td>
                                    <td class="col-menu">
                                        <x-ui.row-menu :label="'Actions for '.$address" :id="'webhook-menu-'.$webhook->id">
                                            @if ($webhook->is_active)
                                                <form method="POST" action="{{ route('admin.settings.webhooks.test', $webhook) }}">
                                                    @csrf
                                                    <x-ui.menu-item icon="activity" type="submit">Send a test</x-ui.menu-item>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('admin.settings.webhooks.rotate', $webhook) }}">
                                                @csrf
                                                <x-ui.menu-item icon="key" type="submit">New secret</x-ui.menu-item>
                                            </form>
                                            <form method="POST" action="{{ route('admin.settings.webhooks.toggle', $webhook) }}">
                                                @csrf
                                                <x-ui.menu-item :icon="$webhook->is_active ? 'x' : 'check'" type="submit">{{ $webhook->is_active ? 'Turn off' : 'Turn on' }}</x-ui.menu-item>
                                            </form>
                                            <hr class="menu__sep">
                                            <form method="POST" action="{{ route('admin.settings.webhooks.destroy', $webhook) }}">
                                                @csrf
                                                @method('DELETE')
                                                <x-ui.menu-item icon="trash" type="submit" danger
                                                    data-confirm="Delete this webhook?"
                                                    data-confirm-text="The address stops getting messages at once. This cannot be undone."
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

        @php $ticked = old('events', array_keys(\App\Models\Webhook::EVENTS)); @endphp
        <x-ui.form id="webhook-form" mode="beside" :action="route('admin.settings.webhooks.store')" save-label="Add webhook" autocomplete="off">
            <x-ui.settings-sheet title="New webhook">
                <x-ui.input name="url" label="Address" type="url" required maxlength="2000" placeholder="https://" mono />
                <div class="set-sheet__pad">
                    <div class="api-areas">
                        <fieldset class="api-area">
                            <legend class="label">Orders</legend>
                            @foreach (\App\Models\Webhook::EVENTS as $event => $word)
                                <x-ui.checkbox name="events[]" :value="$event" :label="ucfirst($word)" :checked="in_array($event, (array) $ticked, true)" />
                            @endforeach
                        </fieldset>
                    </div>
                    @error('events')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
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
                    <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Endpoint, SKU or order" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Type</span>
                    <select class="select" name="type">
                        @foreach (\App\Http\Controllers\Admin\Settings\ApiSyncLogController::TYPES as $value => $typeLabel)
                            <option value="{{ $value }}" @selected((string) request('type') === (string) $value)>{{ $typeLabel }}</option>
                        @endforeach
                    </select>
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
                        data-confirm="Delete all logs?"
                        data-confirm-text="Every logged API call and webhook delivery goes. This cannot be undone."
                        data-confirm-label="Delete all">Delete all logs</x-ui.button>
                </form>
            @endif
        </div>

        @if ($total === 0)
            <section class="sheet" aria-label="API log">
                @if ($filtered)
                    <x-ui.empty icon="search" title="Nothing matches these filters">
                        <x-ui.button :href="$logUrl">Clear filters</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="log" title="Nothing logged yet" line="Every call made to this store's API is listed here while Log API calls is on, and every message sent to a webhook." />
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
                                <tr data-log="{{ $log->kind }}-{{ $log->id }}">
                                    <td class="set-when">
                                        <span class="mono" title="{{ $log->created_at?->timezone($tz)->format('M j, Y H:i:s') }}">{{ $log->created_at?->timezone($tz)->format('M j, H:i') }}</span>
                                        @if ($log->ip_address)
                                            <span class="rowsub mono hide-phone">{{ $log->ip_address }}</span>
                                        @endif
                                    </td>
                                    @if ($log->kind === 'webhook')
                                        @php [$result, $resultTone] = $deliveryResult($log); @endphp
                                        <td>
                                            <span class="api-log__call">
                                                <x-ui.badge state="neutral">Webhook</x-ui.badge>
                                                <span>{{ $deliveryWords($log) }}</span>
                                            </span>
                                            <span class="rowsub mono api-log__endpoint">{{ parse_url((string) $log->url, PHP_URL_HOST) ?: '…' }}</span>
                                        </td>
                                        <td class="hide-phone"></td>
                                        <td class="num hide-phone">@if ($log->response_time_ms !== null)<span class="mono">{{ $log->response_time_ms }} ms</span>@endif</td>
                                        <td class="col-status"><x-ui.badge :state="$resultTone">{{ $result }}</x-ui.badge></td>
                                    @else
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
                                    @endif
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
