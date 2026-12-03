{{-- One courier's own settings page, drawn from its settingsSchema() with its actions (Test
     Connection, Refresh statuses) and its order status mapping, so a new courier gets this page
     without a view of its own. The header carries the courier's state; the webhook URL, when the
     courier pushes updates, sits above the form. One form, saved from the header or the save bar;
     the page's other actions post their own small forms. --}}
@php
    $formId = 'courier-settings-form';
    $key = $courier->getKey();
    $name = $courier->getName();
    $stateLine = $courierState['credentialHint'] ?: null;
@endphp
<x-courier-fulfillment::space :title="$name" :active="$key" :heading="$name" :line="$stateLine">
    <x-slot:actions>
        <span class="fq-state">
            <x-ui.badge :state="$courierState['enabled'] ? 'good' : 'neutral'">{{ $courierState['enabled'] ? 'Enabled' : 'Disabled' }}</x-ui.badge>
            @if ($courierState['modeLabel'])
                <x-ui.badge state="warn">{{ $courierState['modeLabel'] }}</x-ui.badge>
            @endif
        </span>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    {{-- Forms cannot nest, so the page's other actions post these, by form="". --}}
    <form id="refresh-statuses-form" method="POST" action="{{ route('admin.fulfillment.settings.refresh-statuses', $key) }}" hidden>@csrf</form>
    @if ($key === 'spx' && empty($settings['spx_user_id']))
        <form id="create-account-form" method="POST" action="{{ route('admin.fulfillment.settings.create-account', $key) }}" hidden>@csrf</form>
    @endif

    {{-- This courier's webhook URL: generated here and never editable. A courier with no push
         updates has none. --}}
    @if (! empty($webhookUrl))
        <x-ui.settings-sheet title="Webhook URL" line="Unique to this store. A courier given the wrong one cannot push its status updates.">
            <div class="set-sheet__pad">
                <div class="set-code">
                    <textarea id="courier-webhook" class="set-code__text" rows="1" readonly spellcheck="false" data-select-all aria-label="{{ $name }} webhook URL">{{ $webhookUrl }}</textarea>
                    <x-ui.button size="row" icon="copy" data-copy="courier-webhook">Copy</x-ui.button>
                </div>
            </div>
        </x-ui.settings-sheet>
    @endif

    <x-ui.form :id="$formId" :action="route('admin.fulfillment.settings.courier.update', $key)" autocomplete="off">
        <div @if ($modeFieldKey) x-data="{ mode: @js((string) $initialMode) }" @endif class="fq-courier-form">
            <x-ui.settings-sheet :title="$name" line="The account and the booking defaults.">
                @if ($key === 'spx')
                    {{-- SPX's test environment only accepts bookings for the recipients it whitelists,
                         so a real address fails there with an unrelated-looking error. --}}
                    <div class="set-sheet__pad" x-show="mode === 'uat'" x-cloak>
                        <p class="note note--warn"><x-ui.icon name="alert" />UAT mode: SPX's test environment only accepts bookings for the recipients listed in its guide, NSS OpenAPI UAT Order Creation Guide.pdf. Switch to Production once SPX has approved this integration.</p>
                    </div>
                    {{-- Only before a User ID exists; afterwards the User ID and User Secret fields
                         are the way to change it. --}}
                    @if (empty($settings['spx_user_id']))
                        <div class="set-sheet__row">
                            <span><x-ui.badge state="warn">No SPX shipper account yet</x-ui.badge></span>
                            <span class="btns">
                                <x-ui.button size="row" type="submit" form="create-account-form">Create shipper account</x-ui.button>
                                <button type="button" class="help" data-tip="Creates a User ID and User Secret through SPX using this store's pickup contact number, and saves both here." aria-label="About Create shipper account">?</button>
                            </span>
                        </div>
                    @endif
                @endif

                @foreach ($topFields as $field)
                    {{-- The pouch presets get their own editor below, posting the same setting. --}}
                    @continue($field['key'] === 'spx_pouch_presets')
                    @include('courier-fulfillment::partials.schema-field', [
                        'field' => $field,
                        'value' => $settings[$field['key']] ?? null,
                        'masked' => $masked[$field['key']] ?? null,
                        'unreadable' => $unreadable[$field['key']] ?? false,
                        'courierKey' => $key,
                        'isModeField' => $field['key'] === $modeFieldKey,
                    ])
                    @if (! empty($seriesStatus) && ($seriesStatus['after'] ?? null) === $field['key'])
                        {{-- How much of the courier's block of tracking numbers is left, under the
                             field that completes the block. --}}
                        <div class="set-sheet__row fq-series" data-series-status>
                            @if (isset($seriesStatus['error']))
                                <x-ui.badge state="bad">{{ $seriesStatus['error'] }}</x-ui.badge>
                            @else
                                <span class="btns">
                                    <x-ui.badge :state="$seriesStatus['near_end'] ? 'warn' : 'neutral'">{{ number_format($seriesStatus['remaining']) }} left of {{ number_format($seriesStatus['size']) }}</x-ui.badge>
                                    @if ($seriesStatus['remaining'] === 0)
                                        <span class="fq-bad">Used up. Request a new block from {{ $name }}.</span>
                                    @elseif ($seriesStatus['near_end'])
                                        <span class="note note--warn">Running low. Request a new block from {{ $name }}.</span>
                                    @endif
                                </span>
                                <span class="btns">
                                    @if ($seriesStatus['next'])
                                        <span class="rowsub">Next <span class="mono">{{ $seriesStatus['next'] }}</span></span>
                                    @endif
                                    <button type="button" class="help" data-tip="{{ $name }} does not issue a number per booking. It assigns this store a block, and each booking takes the next number from it. A number {{ $name }} rejected is used again; one it accepted, or whose answer was lost, is never reused, even after a cancel. Ask for a new block well before this one runs out." aria-label="About the tracking number block">?</button>
                                </span>
                            @endif
                        </div>
                    @endif
                @endforeach

                @if ($key === 'spx')
                    @php
                        $pouchField = collect($topFields)->firstWhere('key', 'spx_pouch_presets');
                        $pouchRaw = $settings['spx_pouch_presets'] ?? null;
                        $pouchDecoded = $pouchRaw ? json_decode($pouchRaw, true) : null;
                        $pouchPresets = (is_array($pouchDecoded) && $pouchDecoded !== [])
                            ? array_values($pouchDecoded)
                            : \Extensions\CourierFulfillment\Couriers\Spx\SpxFulfillment::DEFAULT_POUCH_PRESETS;
                    @endphp
                    {{-- The pouch presets, edited as rows. Only the hidden input posts: the rows as
                         JSON, the same setting and format a text field would send. After a row is
                         added, removed or edited, the hidden input reports a change so the save bar
                         counts it. --}}
                    <div class="set-sheet__pad" x-data="{ presets: {{ \Illuminate\Support\Js::from($pouchPresets) }}, sync() { this.$nextTick(() => this.$refs.pouchJson.dispatchEvent(new Event('change', { bubbles: true }))); } }" @input="sync()">
                        <span class="label">
                            Pouch presets
                            @if (! empty($pouchField['help']))<button type="button" class="help" data-tip="{{ $pouchField['help'] }}" aria-label="About Pouch presets">?</button>@endif
                        </span>
                        <template x-for="(p, idx) in presets" :key="idx">
                            <div class="fq-pouch">
                                <input type="text" x-model="p.label" :aria-label="'Preset ' + (idx + 1) + ' label'" placeholder="Medium" class="input input--row">
                                <input type="number" step="0.1" min="0.1" x-model.number="p.length_cm" :aria-label="'Preset ' + (idx + 1) + ' length (cm)'" placeholder="L cm" class="input input--row mono">
                                <input type="number" step="0.1" min="0.1" x-model.number="p.width_cm" :aria-label="'Preset ' + (idx + 1) + ' width (cm)'" placeholder="W cm" class="input input--row mono">
                                <input type="number" step="0.1" min="0.1" x-model.number="p.height_cm" :aria-label="'Preset ' + (idx + 1) + ' height (cm)'" placeholder="H cm" class="input input--row mono">
                                <input type="number" step="0.1" min="0.1" x-model.number="p.max_weight_kg" :aria-label="'Preset ' + (idx + 1) + ' max kg'" placeholder="Max kg" class="input input--row mono">
                                <button type="button" class="btn btn--ghost btn--row btn--icon" @click="presets.splice(idx, 1); sync()"
                                    :disabled="presets.length <= 1" :aria-label="'Remove preset ' + (idx + 1)"><x-ui.icon name="trash" /></button>
                            </div>
                        </template>
                        <div>
                            <button type="button" class="btn btn--secondary btn--row"
                                @click="presets.push({label: '', length_cm: null, width_cm: null, height_cm: null, max_weight_kg: null}); sync()"><x-ui.icon name="plus" />Add preset</button>
                        </div>
                        <input type="hidden" name="settings[spx_pouch_presets]" x-ref="pouchJson" :value="JSON.stringify(presets)">
                    </div>
                @endif

                {{-- Test Connection asks the live provider with the saved credentials. --}}
                <div class="set-sheet__row" x-data="{ testing: false, result: null }">
                    <span class="btns">
                        <button type="button" class="btn btn--secondary btn--row" data-test-connection
                            @click="testing = true; result = null;
                                fetch('{{ route('admin.fulfillment.test-connection', $key) }}', {method: 'POST', headers: {'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json'}})
                                .then(r => r.json()).then(d => result = d).finally(() => testing = false)">
                            <span x-show="!testing">Test Connection</span><span x-show="testing" x-cloak>Testing&hellip;</span>
                        </button>
                    </span>
                    <span x-show="result" x-cloak x-text="result?.message" :class="result?.ok ? 'badge badge--good' : 'badge badge--bad'"></span>
                </div>
            </x-ui.settings-sheet>

            @foreach ($modeGroups as $modeValue => $fields)
                <div x-show="mode === '{{ $modeValue }}'" x-cloak class="fq-modegroup">
                    <x-ui.settings-sheet :title="ucfirst($modeValue).' credentials'" :id="'sheet-'.$modeValue.'-credentials'">
                        @foreach ($fields as $field)
                            @include('courier-fulfillment::partials.schema-field', [
                                'field' => $field,
                                'value' => $settings[$field['key']] ?? null,
                                'masked' => $masked[$field['key']] ?? null,
                                'unreadable' => $unreadable[$field['key']] ?? false,
                                'courierKey' => $key,
                                'isModeField' => false,
                            ])
                        @endforeach
                    </x-ui.settings-sheet>
                </div>
            @endforeach

            {{-- Courier status to order status. A courier with no status list of its own gets no
                 section, and one that publishes none gets no Refresh. --}}
            @if (! empty($courierStatuses))
                <x-ui.settings-sheet title="Order status mapping" line="A row left blank still tracks on the fulfillment page; it just never moves the order's own status.">
                    @if ($canRefreshStatuses ?? true)
                        <x-slot:tools>
                            <x-ui.button size="row" type="submit" form="refresh-statuses-form">Refresh from {{ $name }}</x-ui.button>
                        </x-slot:tools>
                    @endif
                    <div class="tscroll">
                        <table class="table fq-place">
                            <caption class="sr-only">Order status mapping</caption>
                            <thead>
                                <tr>
                                    <th>{{ $name }} status</th>
                                    <th>Order status</th>
                                </tr>
                            </thead>
                            @foreach ($courierStatusGroups as $groupLabel => $groupStatuses)
                                <tbody>
                                    @if ($groupLabel !== '')
                                        <tr class="fq-group"><th colspan="2" scope="colgroup">{{ $groupLabel }}</th></tr>
                                    @endif
                                    @foreach ($groupStatuses as $statusKey => $label)
                                        <tr>
                                            <td>
                                                {{ $label }}
                                                @if ($label !== $statusKey)
                                                    <span class="rowsub mono">{{ $statusKey }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                <select name="settings[{{ $key }}_status_map][{{ $statusKey }}][order_status_id]"
                                                        class="select select--row" aria-label="Order status for {{ $label }}">
                                                    <option value="">(none)</option>
                                                    @foreach ($orderStatuses as $id => $statusName)
                                                        <option value="{{ $id }}" @selected((string) ($statusMap[$statusKey]['order_status_id'] ?? '') === (string) $id)>{{ $statusName }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </x-ui.settings-sheet>
            @endif
        </div>
    </x-ui.form>
</x-courier-fulfillment::space>
