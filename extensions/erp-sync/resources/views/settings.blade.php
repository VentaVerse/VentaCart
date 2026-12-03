{{-- ERP sync: the keys anything may call the API with, what each one may reach, and whether its
     calls are logged. A key just made shows once, in a banner with Copy, since only a fingerprint
     is stored. The keys are a kit list with Delete in each row's menu, behind the kit's confirm.
     New key and Sync logging are forms of their own, each saved at its end. The extension's own
     actions sit in the header. --}}
@php
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('erp-sync');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $newKey = session('new_api_key');
@endphp
<x-admin.page title="ERP sync" line="The keys anything may call the API with, what each one may reach, and what gets logged when it does."
    :trail="[['Extensions', route('admin.extensions.index')]]" :styles="['resources/css/pages/settings.css', 'resources/css/pages/marketing.css']">
    @if ($module)
        <x-slot:actions>
            @include('admin.extensions.partials.row-actions')
        </x-slot:actions>
    @endif
    @if (is_string($newKey) || session('error'))
        <x-slot:banners>
            @if (is_string(session('error')) && session('error') !== '')
                <x-ui.banner state="bad" data-refusal><strong>{{ session('error') }}</strong></x-ui.banner>
            @endif
            @if (is_string($newKey) && $newKey !== '')
                <x-ui.banner state="good" data-new-key>
                    <strong>Key created: {{ session('new_api_key_label') }}.</strong> Copy it now. Only a fingerprint is kept, so it cannot be shown again.
                    <div class="set-test__line erp-key" x-data="{ copied: false, async copy() { if (! await window.vCopy($refs.key.value)) return; this.copied = true; setTimeout(() => this.copied = false, 2000); } }">
                        <input class="input mono" type="text" x-ref="key" readonly value="{{ $newKey }}" aria-label="New API key" onclick="this.select()">
                        <x-ui.button size="row" x-on:click="copy()"><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></x-ui.button>
                    </div>
                </x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div class="pay-page erp-page">
        <h2 class="mk-subhead">API keys</h2>
        @if ($keys->isEmpty())
            <section class="sheet" aria-label="API keys">
                <x-ui.empty icon="key" title="No keys yet" line="Nothing can call the API until a key is created below." />
            </section>
        @else
            <x-ui.table caption="API keys" phone="cards" class="table-marketing">
                <x-slot:head>
                    <tr>
                        <th>Name</th>
                        <th>Key</th>
                        <th>Permissions</th>
                        <th class="col-date">Last used</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($keys as $key)
                    @php
                        $granted = [];
                        foreach ($areas as $area) {
                            $keyModes = $key->abilities[$area] ?? [];
                            if ($keyModes) {
                                $granted[] = ucfirst($area).' '.implode(' and ', $keyModes);
                            }
                        }
                    @endphp
                    <tr data-api-key="{{ $key->id }}">
                        <td class="is-wide" data-label="Name">{{ $key->label }}</td>
                        <td data-label="Key"><span class="mono mk-quiet">{{ $key->prefix }}&hellip;</span></td>
                        <td class="is-wide" data-label="Permissions">{{ implode(', ', $granted) }}</td>
                        {{-- A key nobody has used is one it is safe to delete. --}}
                        <td class="col-date" data-label="Last used">@if ($key->last_used_at){{ $key->last_used_at->diffForHumans() }}@else<span class="mk-quiet">Never</span>@endif</td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for '.$key->label" :id="'api-key-menu-'.$key->id">
                                <form method="POST" action="{{ route('admin.erp-sync.keys.destroy', $key) }}">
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
            </x-ui.table>
        @endif

        <x-ui.form id="api-key-form" mode="beside" :action="route('admin.erp-sync.keys.store')" save-label="Create key" autocomplete="off" class="mk-gap">
            <x-ui.settings-sheet title="New key" line="Name it after what will use it, and tick only what it needs.">
                <x-ui.input name="label" label="Name" required maxlength="60" placeholder="ERP, reporting, warehouse app" />
                <div class="set-sheet__pad">
                    <div class="erp-areas">
                        @foreach ($areas as $area)
                            <fieldset class="erp-area">
                                <legend class="label">{{ ucfirst($area) }}</legend>
                                @foreach ($modes as $mode)
                                    <x-ui.checkbox :name="'abilities['.$area.'][]'" :value="$mode" :label="ucfirst($mode)" />
                                @endforeach
                                @if ($area === 'reviews')
                                    {{-- The tick exists so a key is ready when a read endpoint is added;
                                         today there is none to govern. --}}
                                    <p class="note">Read has no endpoint yet.</p>
                                @endif
                            </fieldset>
                        @endforeach
                    </div>
                </div>
            </x-ui.settings-sheet>
        </x-ui.form>

        <x-ui.form id="sync-logging-form" mode="beside" save-variant="secondary" :action="route('admin.settings.update')" autocomplete="off" class="mk-gap">
            <input type="hidden" name="_redirect" value="{{ route('admin.erp-sync.settings') }}">
            <x-ui.settings-sheet title="Sync logging">
                <x-ui.switch name="groups[api][api_sync_log_enabled]" label="Log API sync requests" :checked="$logEnabled" />
                <div class="set-sheet__row">
                    <span class="note">The logged calls are under Settings, Logs.</span>
                    <x-ui.button size="row" :href="route('admin.api-sync-logs.index')">API logs</x-ui.button>
                </div>
            </x-ui.settings-sheet>
        </x-ui.form>
    </div>
</x-admin.page>
