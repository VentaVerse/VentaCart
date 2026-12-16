{{-- Marketing > Email: who gets it, the subject and the message, then a test to yourself or the
     send. One send runs at a time; its progress shows at the top and keeps updating, also after
     the page is closed and opened again. A send that stopped part way continues with one button. --}}
@php
    $formId = 'email-form';
    $audienceType = (string) old('audience_type', 'subscribers');
    $busy = $send !== null && ! $send['done'];
    $failed = $errors->any();
    $pickedCustomerItems = $pickedCustomers->map(fn ($c) => ['id' => (int) $c->id, 'name' => trim($c->first_name.' '.$c->last_name) ?: $c->email, 'note' => (string) $c->email])->all();
    $pickedProductItems = $pickedProducts->map(fn ($p) => ['id' => (int) $p->id, 'name' => (string) $p->name, 'note' => (string) $p->sku])->all();
@endphp
<x-admin.page title="Email" :styles="['resources/css/pages/marketing.css', 'resources/css/pages/settings.css', 'extensions/email-campaigns/resources/css/email-campaigns.css']">
    <x-slot:actions>
        <x-ui.button icon="inbox" data-send-test>Send test email</x-ui.button>
        <x-ui.button type="submit" variant="primary" icon="megaphone" :form="$formId" data-send-button
            data-confirm="Send this email?" data-confirm-label="Send" :disabled="$busy">Send</x-ui.button>
    </x-slot:actions>
    <x-slot:banners>
        @if (session('error'))
            <x-ui.banner state="bad"><strong>{{ session('error') }}</strong></x-ui.banner>
        @elseif ($failed)
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was sent. Check the fields marked below.</strong></x-ui.banner>
        @endif
        <div class="ec-send" data-send-status data-status-url="{{ route('admin.email-campaigns.status') }}" @if (! $send) hidden @endif>
            <x-ui.banner state="info">
                <span class="ec-send__line" aria-live="polite">
                    <strong data-send-line>
                        @if ($send)
                            Sent {{ number_format($send['sent']) }} of {{ number_format($send['total']) }}{{ $send['done'] ? '.' : '' }}
                        @endif
                    </strong>
                    <span data-send-subject>{{ $send['subject'] ?? '' }}</span>
                    <span data-send-refused @if (! $send || $send['refused'] === 0) hidden @endif>{{ number_format($send['refused'] ?? 0) }} {{ ($send['refused'] ?? 0) === 1 ? 'address was' : 'addresses were' }} refused.</span>
                </span>
                <x-slot:action>
                    <form method="post" action="{{ $send ? route('admin.email-campaigns.continue', $send['id']) : '#' }}" data-send-continue data-continue-url="{{ route('admin.email-campaigns.continue', 0) }}" @if (! $send || ! $send['can_continue']) hidden @endif>
                    @csrf
                    <x-ui.button type="submit" size="row" icon="megaphone">Continue sending</x-ui.button>
                </form>
                </x-slot:action>
            </x-ui.banner>
        </div>
    </x-slot:banners>

    <form id="{{ $formId }}" method="post" action="{{ route('admin.email-campaigns.send') }}" autocomplete="off"
          data-count-url="{{ route('admin.email-campaigns.recipient-count') }}" data-test-url="{{ route('admin.email-campaigns.test') }}">
        @csrf
        <section class="sheet card ec-page" aria-label="Email">
            <div class="stack">
                <x-ui.select name="audience_type" id="ec-audience" label="To" :options="$audiences" :value="$audienceType" required data-audience />

                <div data-audience-show="group" @if ($audienceType !== 'group') hidden @endif>
                    <x-ui.select name="group_id" id="ec-group" label="Customer group" placeholder="Choose a group"
                        :options="$groups->pluck('name', 'id')->all()" :value="(string) old('group_id', '')" data-audience-input />
                </div>

                <div data-audience-show="selected" @if ($audienceType !== 'selected') hidden @endif>
                    @include('email-campaigns::partials.picker', [
                        'pickerId' => 'customers', 'field' => 'customer_ids', 'label' => 'Customers',
                        'placeholder' => 'Search by name or email', 'url' => route('admin.email-campaigns.customers'),
                        'items' => $pickedCustomerItems, 'empty' => 'No customers added yet.',
                    ])
                </div>

                <div data-audience-show="products" @if ($audienceType !== 'products') hidden @endif>
                    @include('email-campaigns::partials.picker', [
                        'pickerId' => 'products', 'field' => 'product_ids', 'label' => 'Products',
                        'placeholder' => 'Search by name or SKU', 'url' => route('admin.email-campaigns.products'),
                        'items' => $pickedProductItems, 'empty' => 'No products added yet.',
                    ])
                </div>

                <div class="ec-count" aria-live="polite">
                    <span class="ec-count__value mono" data-count>…</span>
                    <span class="ec-count__label" data-count-label>people will get this email</span>
                </div>

                <x-ui.input name="subject" id="ec-subject" label="Subject" required maxlength="255" :value="old('subject', '')" />

                @include('email-campaigns::partials.body-editor', ['formId' => $formId, 'value' => old('body', ''), 'locked' => false])
            </div>
        </section>
    </form>

    @push('scripts')
        <script>
            (function () {
                var form = document.getElementById(@js($formId));
                var audience = form.querySelector('[data-audience]');
                var countEl = form.querySelector('[data-count]');
                var countLabel = form.querySelector('[data-count-label]');
                var sendButton = document.querySelector('[data-send-button]');
                var count = 0;
                var countTimer = null;
                var asked = 0;

                function plural(n, one, many) { return n === 1 ? one : many; }

                // Show the extra field the To choice needs; the others stay out of the way.
                function showFor(type) {
                    form.querySelectorAll('[data-audience-show]').forEach(function (el) {
                        el.hidden = el.getAttribute('data-audience-show') !== type;
                    });
                }

                // How many people get it, for the choice as it stands.
                async function recount() {
                    var ticket = ++asked;
                    var params = new URLSearchParams();
                    var type = audience.value;
                    params.set('audience_type', type);
                    if (type === 'group' && form.elements.group_id.value) params.set('group_id', form.elements.group_id.value);
                    var field = type === 'selected' ? 'customer_ids[]' : (type === 'products' ? 'product_ids[]' : null);
                    if (field) form.querySelectorAll('input[name="' + field + '"]').forEach(function (el) { params.append(field, el.value); });
                    countEl.textContent = '…';
                    try {
                        var res = await fetch(form.dataset.countUrl + '?' + params.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (ticket !== asked) return;
                        var data = await res.json();
                        count = res.ok ? Number(data.count) || 0 : 0;
                    } catch (e) {
                        if (ticket !== asked) return;
                        count = 0;
                    }
                    countEl.textContent = count.toLocaleString('en-US');
                    countLabel.textContent = plural(count, 'person will get this email', 'people will get this email');
                    sendButton.setAttribute('data-confirm', 'Send this email to ' + count.toLocaleString('en-US') + ' ' + plural(count, 'person', 'people') + '?');
                }
                function recountSoon() { clearTimeout(countTimer); countTimer = setTimeout(recount, 200); }

                audience.addEventListener('change', function () { showFor(audience.value); recountSoon(); });
                if (form.elements.group_id) form.elements.group_id.addEventListener('change', recountSoon);
                form.addEventListener('picker:changed', recountSoon);
                showFor(audience.value);
                recount();

                // The test goes to the signed-in admin and never leaves the page.
                document.querySelector('[data-send-test]').addEventListener('click', function () {
                    if (window.tinymce) tinymce.triggerSave();
                    var subject = document.getElementById('ec-subject');
                    if (!subject.value) { subject.reportValidity(); return; }
                    window.vPost(form.dataset.testUrl, { subject: subject.value, body: document.getElementById('ec-body').value, audience_type: audience.value });
                });

                // The send's progress, read again every few seconds until it ends.
                var box = document.querySelector('[data-send-status]');
                var line = box.querySelector('[data-send-line]');
                var subjectEl = box.querySelector('[data-send-subject]');
                var refused = box.querySelector('[data-send-refused]');
                var cont = box.querySelector('[data-send-continue]');
                var running = @js($busy);

                function draw(send) {
                    box.hidden = !send;
                    if (!send) return;
                    var n = function (v) { return Number(v).toLocaleString('en-US'); };
                    line.textContent = 'Sent ' + n(send.sent) + ' of ' + n(send.total) + (send.done ? '.' : '');
                    subjectEl.textContent = send.subject;
                    refused.hidden = send.refused === 0;
                    refused.textContent = n(send.refused) + ' ' + plural(send.refused, 'address was', 'addresses were') + ' refused.';
                    cont.hidden = !send.can_continue;
                    cont.action = cont.dataset.continueUrl.replace(/\/0\/continue$/, '/' + send.id + '/continue');
                    sendButton.disabled = !send.done;
                }

                async function poll() {
                    try {
                        var res = await fetch(box.dataset.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (res.ok) {
                            var data = await res.json();
                            draw(data.send);
                            running = data.send && !data.send.done;
                        }
                    } catch (e) { /* the next poll tries again */ }
                    if (running) setTimeout(poll, 3000);
                }
                if (running) setTimeout(poll, 2000);
            })();
        </script>
    @endpush
</x-admin.page>
