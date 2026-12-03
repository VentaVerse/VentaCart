{{-- UniSMS, the gateway text messages are sent through: three tabs. Settings holds the account
     (a saved key is never sent back to the page; a blank key field keeps it), the sender ID, the
     address and the on switch, then two checks that post without saving: the connection test and
     a test message to a number you type. Status and message holds the template book: each
     template is the text one order status sends, with a live preview rendered by the server.
     Both tabs are one form, saved from the header or the save bar; a refused save opens the tab
     of its first error. Log lists every attempt, opened for its payload and response. The
     extension's own actions sit in the header. --}}
@php
    $formId = 'sms-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('sms-unisms');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $failed = $errors->any();
    $templateErrors = $errors->has('templates') || $errors->has('templates.*');
    $open = $templateErrors ? 'messages' : (in_array(request('tab'), ['settings', 'messages', 'log'], true) ? request('tab') : 'settings');
    $tabs = ['settings' => 'Settings', 'messages' => 'Status and message', 'log' => 'Log'];
    $logStates = ['sent' => 'good', 'failed' => 'bad', 'throttled' => 'warn'];
@endphp
<x-admin.page title="UniSMS" line="The gateway text messages are sent through." :trail="[['Extensions', route('admin.extensions.index')]]"
    :styles="['resources/css/pages/settings.css', 'resources/css/pages/marketing.css', 'extensions/sms-unisms/resources/css/unisms.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="sms-page">
        <div class="tabs" role="tablist" aria-label="UniSMS sections" data-tabs="tab">
            @foreach ($tabs as $key => $label)
                <button type="button" class="tab" role="tab" id="sms-tab-{{ $key }}" aria-controls="sms-panel-{{ $key }}" data-tab="{{ $key }}"
                    aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}"
                    @if ($key === $open && $templateErrors) data-tab-start @endif>{{ $label }}</button>
            @endforeach
        </div>

        {{-- Two tabs, one save: the form holds both panels; each tab only hides its half. The
             browser's own required check is off (novalidate), because a field on a hidden tab
             could not show it; the server checks every field and opens the tab of the first error. --}}
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.extensions.unisms.update') }}" autocomplete="off" novalidate
              data-save-mode="page" @if ($failed) data-start-dirty @endif>
            @csrf

            <div role="tabpanel" id="sms-panel-settings" aria-labelledby="sms-tab-settings" @if ($open !== 'settings') hidden @endif>
                <x-ui.settings-sheet title="Account">
                    <x-slot:tools>
                        @if ($readiness['ready'])
                            <x-ui.badge state="good">Ready to send</x-ui.badge>
                        @else
                            <x-ui.badge state="warn">{{ $readiness['reason'] }}</x-ui.badge>
                        @endif
                    </x-slot:tools>
                    <x-ui.input name="api_key" type="password" label="API key" mono maxlength="500" autocomplete="new-password"
                        :placeholder="$masked ?? 'Paste the key from the gateway'"
                        :help="$masked ? 'A key is saved, ending '.substr($masked, -4).'. Blank keeps it.' : null" />
                    <x-ui.input name="sender_id" label="Sender ID" required maxlength="32" :value="$senderId"
                        help="Registered with the gateway. Philippine telcos refuse a message without one; a new account gets a test ID until its own is approved." />
                    <x-ui.input name="base_url" type="url" label="API address" mono maxlength="255" :value="$baseUrl" />
                    <x-ui.switch name="enabled" label="Send messages through UniSMS" :checked="$enabled" />
                </x-ui.settings-sheet>

                {{-- The checks post on their own and never save: their fields carry no name. --}}
                <x-ui.settings-sheet title="Check the connection" class="mk-gap">
                    <div class="set-sheet__row" x-data="{ busy: false }">
                        <span class="note">Asks the gateway about this account. Costs nothing and sends no message.</span>
                        <button type="button" class="btn btn--secondary btn--row" @disabled(! $masked) x-bind:disabled="busy || {{ $masked ? 'false' : 'true' }}"
                            x-on:click="busy = true; vPost({{ \Illuminate\Support\Js::from(route('admin.extensions.unisms.test')) }}).finally(() => busy = false)">
                            <span x-text="busy ? 'Checking…' : 'Test connection'">Test connection</span>
                        </button>
                    </div>
                </x-ui.settings-sheet>

                <x-ui.settings-sheet title="Send a test message" class="mk-gap">
                    <div class="set-sheet__pad" x-data="{ busy: false, recipient: '', content: {{ \Illuminate\Support\Js::from('Test from '.config('app.name').'.') }} }">
                        <div class="stack">
                            <x-ui.field for="sms-test-to" label="To" help="With the plus and the country code. The gateway refuses a local 09 number.">
                                <input class="input mono" type="tel" id="sms-test-to" x-model="recipient" maxlength="20" placeholder="+639170000000">
                            </x-ui.field>
                            <x-ui.field for="sms-test-message" label="Message">
                                <textarea class="input textarea textarea--short" id="sms-test-message" x-model="content" rows="3" maxlength="{{ \Extensions\SmsUnisms\UniSms::MAX_LENGTH }}"></textarea>
                            </x-ui.field>
                        </div>
                        <div class="mk-acts">
                            <button type="button" class="btn btn--secondary" @disabled(! $readiness['ready'])
                                x-bind:disabled="busy || {{ $readiness['ready'] ? 'false' : 'true' }} || ! recipient.trim() || ! content.trim()"
                                x-on:click="busy = true; vPost({{ \Illuminate\Support\Js::from(route('admin.extensions.unisms.send-test')) }}, { recipient, content }).finally(() => busy = false)">
                                <span x-text="busy ? 'Sending…' : 'Send'">Send</span>
                            </button>
                        </div>
                    </div>
                </x-ui.settings-sheet>
            </div>

            <div role="tabpanel" id="sms-panel-messages" aria-labelledby="sms-tab-messages" @if ($open !== 'messages') hidden @endif>
                {{-- Every template is a set of real fields in this one form, so adding, editing and
                     deleting only raise the save bar, and Discard puts everything back. Only the
                     chosen template shows; the rest stay in the form, hidden. --}}
                <section class="sheet" aria-labelledby="sms-templates-title"
                    x-data="{
                        items: [],
                        statuses: {{ \Illuminate\Support\Js::from($statuses) }},
                        errors: {{ \Illuminate\Support\Js::from(collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'templates.'))) }},
                        cur: null,
                        seq: 0,
                        preview: { text: '', chars: 0, segments: 0, unicode: false, busy: false },
                        _timer: null,
                        init() {
                            this.items = {{ \Illuminate\Support\Js::from(array_values($templates)) }}.map((t) => this.shape(t));
                            const failed = this.items.findIndex((t, i) => Object.keys(this.errors).some((k) => k.startsWith('templates.' + i + '.')));
                            this.cur = this.items[failed >= 0 ? failed : 0]?.key ?? null;
                            this.$watch('cur', () => this.render());
                            this.render();
                        },
                        shape(t) {
                            return { key: 'k' + (++this.seq), id: t.id ? Number(t.id) : null, title: t.title ?? '', message: t.message ?? '',
                                     status_id: t.status_id ? Number(t.status_id) : null,
                                     is_active: t.is_active === undefined || t.is_active === null ? true : [true, 1, '1'].includes(t.is_active) };
                        },
                        get current() { return this.items.find((t) => t.key === this.cur) ?? null; },
                        changed() { this.$nextTick(() => this.$root.dispatchEvent(new Event('input', { bubbles: true }))); },
                        add() {
                            const t = this.shape({ message: {{ \Illuminate\Support\Js::from(\Extensions\SmsUnisms\UniSms::DEFAULT_TEMPLATE) }} });
                            this.items.push(t);
                            this.cur = t.key;
                            this.changed();
                            this.$nextTick(() => this.$root.querySelector('[data-title=' + t.key + ']')?.focus());
                        },
                        remove(key) {
                            const at = this.items.findIndex((t) => t.key === key);
                            this.items.splice(at, 1);
                            this.errors = {};
                            this.cur = this.items[Math.min(at, this.items.length - 1)]?.key ?? null;
                            this.changed();
                        },
                        owner(id, key) { return this.items.find((t) => t.key !== key && t.status_id === id)?.title || 'another template'; },
                        claimed(id, key) { return this.items.some((t) => t.key !== key && t.status_id === id); },
                        status(id) { return this.statuses.find((s) => s.id === id) ?? null; },
                        err(i, field) { return (this.errors['templates.' + i + '.' + field] ?? [])[0] ?? null; },
                        hasErr(i) { return Object.keys(this.errors).some((k) => k.startsWith('templates.' + i + '.')); },
                        render() {
                            clearTimeout(this._timer);
                            const t = this.current;
                            if (! t) return;
                            this.preview.busy = true;
                            this._timer = setTimeout(() => {
                                const ask = ++this.seq;
                                fetch({{ \Illuminate\Support\Js::from(route('admin.extensions.unisms.preview')) }}, {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                                               'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '' },
                                    body: JSON.stringify({ message: t.message, status_id: t.status_id }),
                                }).then((r) => r.ok ? r.json() : null).then((p) => {
                                    if (! p || ask !== this.seq) return;
                                    this.preview = { ...p, busy: false };
                                }).catch(() => { this.preview.busy = false; });
                            }, 250);
                        },
                    }">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="sms-templates-title">Templates</h2>
                        <div class="sheet__tools">
                            <span class="sms-count" aria-live="polite"><strong x-text="items.filter((t) => t.status_id && t.is_active).length"></strong> of {{ count($statuses) }} statuses send a text</span>
                            <x-ui.button size="row" icon="plus" x-on:click="add()">Add template</x-ui.button>
                        </div>
                    </div>

                    @error('templates')
                        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
                    @enderror

                    <div class="sms-book" x-show="items.length > 0">
                        <div class="sms-book__list" role="tablist" aria-label="Templates" aria-orientation="vertical">
                            <template x-for="(t, i) in items" :key="t.key">
                                <button type="button" class="sms-book__item" role="tab"
                                        :aria-selected="cur === t.key ? 'true' : 'false'"
                                        :class="{ 'is-invalid': hasErr(i) }"
                                        @click="cur = t.key">
                                    <span class="sms-book__titlerow">
                                        <span class="sms-book__title" :class="{ 'is-untitled': ! t.title.trim() }" x-text="t.title.trim() || 'Untitled'"></span>
                                        <span class="sms-book__off" x-show="! t.is_active">Off</span>
                                    </span>
                                    <span class="sms-book__statuses" x-text="status(t.status_id)?.name || 'No status yet'"></span>
                                </button>
                            </template>
                        </div>

                        <div class="sms-book__detail">
                            <template x-for="(t, i) in items" :key="t.key">
                                <div x-show="cur === t.key" class="sms-book__editor" role="tabpanel">
                                    <input type="hidden" :name="'templates[' + i + '][id]'" :value="t.id ?? ''">

                                    <div class="sms-book__top">
                                        <div class="field sms-book__titlefield">
                                            <span class="label"><label :for="'tt-' + t.key">Title</label><span class="req" aria-hidden="true">*</span></span>
                                            <input type="text" class="input" maxlength="100" :id="'tt-' + t.key"
                                                   :data-title="t.key"
                                                   :name="'templates[' + i + '][title]'" x-model="t.title">
                                            <p class="field__error" x-show="err(i, 'title')"><x-ui.icon name="alert" /><span x-text="err(i, 'title')"></span></p>
                                        </div>
                                        {{-- One status per template, found by typing: a store can carry
                                             thirty-odd statuses, too many to scan as ticks. --}}
                                        <div class="field sms-book__statusfield"
                                             x-data="{
                                                 open: false, q: '', active: 0,
                                                 get matches() {
                                                     const n = this.q.trim().toLowerCase();
                                                     return statuses.filter((s) => ! n || s.name.toLowerCase().includes(n));
                                                 },
                                                 show() {
                                                     this.open = true;
                                                     this.q = '';
                                                     this.active = Math.max(0, this.matches.findIndex((s) => s.id === t.status_id));
                                                 },
                                                 close() { this.open = false; this.q = ''; },
                                                 pick(s) {
                                                     if (claimed(s.id, t.key)) return;
                                                     t.status_id = s.id;
                                                     this.close();
                                                     render();
                                                     changed();
                                                 },
                                                 move(step) {
                                                     if (! this.open) { this.show(); return; }
                                                     const n = this.matches.length;
                                                     if (! n) return;
                                                     this.active = (this.active + step + n) % n;
                                                     this.$nextTick(() => this.$refs.list?.querySelector('[data-active=true]')?.scrollIntoView({ block: 'nearest' }));
                                                 },
                                             }"
                                             @click.outside="close()">
                                            <span class="label"><label :for="'st-' + t.key">Order status</label><span class="req" aria-hidden="true">*</span></span>
                                            <input type="hidden" :name="'templates[' + i + '][status_id]'" :value="t.status_id ?? ''">
                                            <div class="sms-combo" :class="{ 'is-open': open }">
                                                <span class="sms-dot sms-combo__dot" aria-hidden="true"
                                                      x-show="status(t.status_id)"
                                                      :class="'sms-dot--' + (status(t.status_id)?.tone ?? 'neutral')"></span>
                                                <input type="text" class="input sms-combo__input" autocomplete="off"
                                                       :id="'st-' + t.key" role="combobox" aria-autocomplete="list"
                                                       :aria-expanded="open ? 'true' : 'false'" :aria-controls="'stl-' + t.key"
                                                       :aria-activedescendant="open && matches[active] ? 'sto-' + t.key + '-' + matches[active].id : ''"
                                                       :placeholder="open && t.status_id ? status(t.status_id)?.name : 'Search order statuses'"
                                                       :value="open ? q : (status(t.status_id)?.name ?? '')"
                                                       @focus="show()" @click="open || show()"
                                                       @input.stop="q = $event.target.value; open = true; active = 0"
                                                       @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                                                       @keydown.enter.prevent="open && matches[active] && pick(matches[active])"
                                                       @keydown.escape.prevent="close()" @keydown.tab="close()">
                                                <ul class="sms-combo__list" role="listbox" x-ref="list" :id="'stl-' + t.key" x-show="open" x-cloak>
                                                    <template x-for="(s, n) in matches" :key="s.id">
                                                        <li role="option" class="sms-combo__opt"
                                                            :id="'sto-' + t.key + '-' + s.id"
                                                            :aria-selected="t.status_id === s.id ? 'true' : 'false'"
                                                            :aria-disabled="claimed(s.id, t.key) ? 'true' : 'false'"
                                                            :data-active="n === active ? 'true' : 'false'"
                                                            @mousedown.prevent="pick(s)" @mousemove="active = n">
                                                            <span class="sms-dot" :class="'sms-dot--' + s.tone" aria-hidden="true"></span>
                                                            <span class="sms-combo__name" x-text="s.name"></span>
                                                            <span class="sms-combo__owner" x-show="claimed(s.id, t.key)" x-text="owner(s.id, t.key)"></span>
                                                        </li>
                                                    </template>
                                                    <li class="sms-combo__none" x-show="matches.length === 0">No status matches.</li>
                                                </ul>
                                            </div>
                                            <p class="field__error" x-show="err(i, 'status_id')"><x-ui.icon name="alert" /><span x-text="err(i, 'status_id')"></span></p>
                                        </div>
                                        <label class="switch sms-book__switch">
                                            <input type="hidden" :name="'templates[' + i + '][is_active]'" value="0">
                                            <input type="checkbox" role="switch" value="1" :name="'templates[' + i + '][is_active]'"
                                                   :checked="t.is_active" @change="t.is_active = $event.target.checked"
                                                   :aria-label="'Send ' + (t.title.trim() || 'this template')">
                                            <span class="switch__track" aria-hidden="true"></span>
                                            <span x-text="t.is_active ? 'On' : 'Off'">On</span>
                                        </label>
                                        <x-ui.button size="row" variant="danger" icon="trash" class="sms-book__delete" x-on:click="remove(t.key)">Delete template</x-ui.button>
                                    </div>

                                    <div class="sms-book__compose">
                                        <div>
                                            <div class="field">
                                                <span class="label">
                                                    <label :for="'tm-' + t.key">Message</label><span class="req" aria-hidden="true">*</span>
                                                    <button type="button" class="help" data-tip="Never a link: Philippine telcos drop texts that carry one." aria-label="About Message: never a link, Philippine telcos drop texts that carry one.">?</button>
                                                </span>
                                                <textarea class="input textarea sms-message" rows="5" :id="'tm-' + t.key"
                                                          maxlength="{{ \Extensions\SmsUnisms\UniSms::MAX_LENGTH }}"
                                                          :name="'templates[' + i + '][message]'"
                                                          x-model="t.message" @input="render()"></textarea>
                                                <p class="field__error" x-show="err(i, 'message')"><x-ui.icon name="alert" /><span x-text="err(i, 'message')"></span></p>
                                            </div>

                                            <div class="sms-chips" role="group" aria-label="Placeholders">
                                                @foreach (\Extensions\SmsUnisms\UniSms::PLACEHOLDERS as $placeholder)
                                                    <button type="button" class="btn btn--secondary btn--row mono" title="Copy"
                                                            @click="vCopy({{ \Illuminate\Support\Js::from('{'.$placeholder.'}') }}).then(ok => { if (!ok) return; const s = $el; const c = s.textContent; s.textContent = 'Copied'; setTimeout(() => s.textContent = c, 1500); })">{{ '{'.$placeholder.'}' }}</button>
                                                @endforeach
                                            </div>
                                        </div>

                                        {{-- Rendered by the server with the method that sends, so every
                                             space and line break here is one the customer gets. --}}
                                        <figure class="sms-phone" aria-label="Preview with a sample order">
                                            <figcaption class="sms-phone__from">
                                                <strong>{{ config('app.name') }}</strong>
                                                <span>Sample order</span>
                                            </figcaption>
                                            <div class="sms-phone__bubble" :class="{ 'is-busy': preview.busy }" x-text="preview.text"></div>
                                            <div class="sms-phone__meter" aria-live="polite">
                                                <span x-show="preview.unicode" class="sms-phone__unicode">Unicode</span>
                                                <span :class="{ 'is-over': preview.segments > 1 }">
                                                    <strong x-text="preview.chars"></strong> characters
                                                    · <strong x-text="preview.segments"></strong>
                                                    <span x-text="preview.segments === 1 ? 'text' : 'texts'"></span>
                                                </span>
                                            </div>
                                        </figure>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div x-show="items.length === 0" x-cloak>
                        <x-ui.empty icon="inbox" title="No SMS templates yet" line="A template is the text one order status sends.">
                            <x-ui.button variant="primary" icon="plus" x-on:click="add()">Add template</x-ui.button>
                        </x-ui.empty>
                    </div>
                </section>
            </div>
        </form>

        {{-- Outside the form: a record to read, not settings to save. --}}
        <div role="tabpanel" id="sms-panel-log" aria-labelledby="sms-tab-log" @if ($open !== 'log') hidden @endif>
            @if ($waiting && $waiting['count'] > 0)
                <x-ui.banner state="warn" role="status">
                    <strong>{{ $waiting['count'] }} {{ \Illuminate\Support\Str::plural('text', $waiting['count']) }} waiting to send</strong>, the oldest queued {{ $waiting['oldest']?->diffForHumans() }}.
                    <x-slot:action><x-ui.button size="row" :href="route('admin.scheduled-tasks.index')">Scheduled tasks</x-ui.button></x-slot:action>
                </x-ui.banner>
            @endif

            <section class="sheet" aria-labelledby="sms-log-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="sms-log-title">Sent messages</h2>
                    <div class="sheet__tools"><span class="sms-count"><strong>{{ number_format($logs->total()) }}</strong> logged</span></div>
                </div>

                @if ($logs->isEmpty())
                    <x-ui.empty icon="inbox" title="Nothing sent yet" line="Every text sent, or refused, is logged here." />
                @else
                    <div class="sms-log">
                        @foreach ($logs as $log)
                            <details class="sms-log__row">
                                <summary class="sms-log__summary">
                                    <span class="sms-log__when mono" title="{{ $log->created_at?->toDayDateTimeString() }}">{{ $log->created_at?->format('M j, g:i A') }}</span>
                                    <span class="sms-log__status"><x-ui.badge :state="$logStates[$log->status] ?? 'neutral'">{{ ucfirst($log->status) }}</x-ui.badge></span>
                                    <span class="sms-log__what">
                                        @if ($log->source === 'test')
                                            Test message
                                        @elseif ($log->order_id)
                                            Order #{{ $log->order_id }}@if ($log->order_status_id && isset($statusNames[$log->order_status_id])), {{ $statusNames[$log->order_status_id] }}@endif
                                        @else
                                            Status change
                                        @endif
                                    </span>
                                    <span class="sms-log__to mono">{{ $log->recipient }}</span>
                                    <span class="sms-log__text">{{ \Illuminate\Support\Str::limit(str_replace("\n", ' ', $log->message), 90) }}</span>
                                </summary>
                                <div class="sms-log__detail">
                                    @if ($log->error)
                                        <p class="sms-log__error">{{ $log->error }}</p>
                                    @endif
                                    <div class="kvs">
                                        <div class="kv"><span>To</span><span class="mono">{{ $log->recipient }}</span></div>
                                        <div class="kv"><span>Sender ID</span><span class="mono">{{ $log->sender_id ?? 'None' }}</span></div>
                                        <div class="kv"><span>HTTP status</span><span class="mono">{{ $log->http_status ?? 'Not sent to the gateway' }}</span></div>
                                        @if ($log->gateway_reference)
                                            <div class="kv"><span>Gateway reference</span><span class="mono">{{ $log->gateway_reference }}</span></div>
                                        @endif
                                        @if ($log->order_id)
                                            <div class="kv"><span>Order</span><span><a class="link mono" href="{{ route('admin.orders.show', $log->order_id) }}">#{{ $log->order_id }}</a></span></div>
                                        @endif
                                    </div>
                                    <div class="sms-log__block">
                                        <span class="label">Message</span>
                                        <pre class="sms-log__pre">{{ $log->message }}</pre>
                                    </div>
                                    @if ($log->responseForHumans())
                                        <div class="sms-log__block">
                                            <span class="label">Response</span>
                                            <pre class="sms-log__pre">{{ $log->responseForHumans() }}</pre>
                                        </div>
                                    @endif
                                </div>
                            </details>
                        @endforeach
                    </div>
                @endif
            </section>
            <x-ui.pager :paginator="$logs->appends(['tab' => 'log'])" :default="25" param="log_per" />
        </div>
    </div>
</x-admin.page>
