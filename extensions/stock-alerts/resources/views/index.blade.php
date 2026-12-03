{{-- Stock alerts: who is waiting for what, and the email they get when it returns. Three figures
     (waiting, notified, failed), then three tabs. Waitlist: a search by product, name or email,
     each request with a checkbox for the kit's bulk bar (Delete, behind the kit's confirm), its
     row menu (Delete), the pager, and the most requested products. Notified: the requests already
     answered. Email template: its subject and body (in the rich text editor) with the
     placeholders to copy, saved at the form's end, and a test send to your own address. The
     extension's own actions sit in the header. --}}
@php
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('stock-alerts');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $tabs = ['waitlist' => 'Waitlist', 'notified' => 'Notified', 'template' => 'Email template'];
    $open = $errors->has('subject') || $errors->has('body') ? 'template' : (array_key_exists((string) $tab, $tabs) ? $tab : 'waitlist');
    $search = is_string($search) ? $search : '';
    $list = route('admin.stock-notifications.index', ['tab' => 'waitlist']);
    $placeholders = ['{customer_name}', '{product_name}', '{product_url}', '{variant_name}', '{product_image}', '{store_name}'];
    $bodyError = $errors->first('body') ?: null;
@endphp
<x-admin.page title="Stock alerts" line="Who is waiting for what, and the email they get when it returns."
    :trail="[['Extensions', route('admin.extensions.index')]]"
    :styles="['resources/css/pages/settings.css', 'resources/css/pages/marketing.css']">
    @if ($module)
        <x-slot:actions>
            @include('admin.extensions.partials.row-actions')
        </x-slot:actions>
    @endif

    <div class="stats">
        <x-ui.stat-tile label="Waiting" :value="number_format($totalWaiting)" />
        <x-ui.stat-tile label="Notified" :value="number_format($totalNotified)" />
        <x-ui.stat-tile label="Failed" :value="number_format($totalFailed)" />
    </div>

    <div class="tabs mk-gap" role="tablist" aria-label="Stock alert sections" data-tabs="tab">
        @foreach ($tabs as $key => $label)
            <button type="button" class="tab" role="tab" id="alerts-tab-{{ $key }}" aria-controls="alerts-panel-{{ $key }}" data-tab="{{ $key }}"
                aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}"
                @if ($key === $open && $open === 'template' && $errors->any()) data-tab-start @endif>{{ $label }}</button>
        @endforeach
    </div>

    <div role="tabpanel" id="alerts-panel-waitlist" aria-labelledby="alerts-tab-waitlist" class="mk-panel" @if ($open !== 'waitlist') hidden @endif>
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ route('admin.stock-notifications.index') }}" role="search" aria-label="Waitlist">
                <input type="hidden" name="tab" value="waitlist">
                <label class="lsearch">
                    <span class="sr-only">Search the waitlist</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Product, name or email" maxlength="200">
                </label>
            </form>
            @if ($search !== '')
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>

        @if ($waitlist->total() === 0)
            <section class="sheet" aria-label="Waitlist">
                @if ($search !== '')
                    <x-ui.empty icon="search" title="Nobody matches" line="Try another product, name or email.">
                        <x-ui.button :href="$list">Clear search</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="inbox" title="Nobody is waiting" line="Shoppers who ask to hear when a product returns show up here." />
                @endif
            </section>
        @else
            <form id="alerts-bulk-delete" method="POST" action="{{ route('admin.stock-notifications.bulk-delete') }}">@csrf</form>
            <x-ui.table caption="Waitlist" phone="cards" class="table-marketing table-waitlist">
                <x-slot:bulk>
                    <x-ui.bulk-bar>
                        <x-ui.button type="submit" variant="danger" size="row" form="alerts-bulk-delete"
                            data-confirm="Delete the selected requests?"
                            data-confirm-text="They leave the waitlist and get no email. This cannot be undone."
                            data-confirm-label="Delete">Delete</x-ui.button>
                    </x-ui.bulk-bar>
                </x-slot:bulk>
                <x-slot:head>
                    <tr>
                        <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every request on this page" data-all-check /></label></th>
                        <th>Customer</th>
                        <th>Product</th>
                        <th>Variant</th>
                        <th class="col-date">Asked</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($waitlist as $item)
                    <tr data-alert="{{ $item->id }}">
                        <td class="col-check" data-label=""><label class="checkcell"><x-ui.checkbox bare name="ids[]" :value="$item->id" form="alerts-bulk-delete" :label="'Select '.$item->email" data-row-check /></label></td>
                        <td class="is-wide" data-label="Customer">
                            {{ $item->name }}
                            <span class="rowsub mk-wrap">{{ $item->email }}</span>
                        </td>
                        <td data-label="Product">@if ($item->product){{ $item->product->name }}@else<span class="mk-quiet">Deleted</span>@endif</td>
                        <td data-label="Variant">@if ($item->variant){{ $item->variant->name }}@else<span class="mk-quiet">None</span>@endif</td>
                        <td class="col-date" data-label="Asked"><span class="mono">{{ $item->created_at->format('Y-m-d') }}</span></td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for '.$item->email" :id="'alert-menu-'.$item->id">
                                <form method="POST" action="{{ route('admin.stock-notifications.destroy', $item) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Remove this request?"
                                        :data-confirm-text="$item->email.' stops waiting for '.($item->product?->name ?? 'this product').'.'"
                                        data-confirm-label="Remove">Remove</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$waitlist->appends(['tab' => 'waitlist'])" :default="20" param="waitlist_per" />
        @endif

        @if ($topProducts->isNotEmpty())
            <h2 class="mk-subhead mk-gap">Most requested</h2>
            <x-ui.table caption="Most requested" phone="cards" class="table-marketing">
                <x-slot:head>
                    <tr><th>Product</th><th class="num">Requests</th><th class="num">Waiting now</th></tr>
                </x-slot:head>
                @foreach ($topProducts as $tp)
                    <tr>
                        <td class="is-wide" data-label="Product">{{ $tp->name }}</td>
                        <td class="num" data-label="Requests"><span class="mono">{{ number_format((int) $tp->total_requests) }}</span></td>
                        <td class="num" data-label="Waiting now"><span @class(['mono', 'mk-tone--warn' => (int) $tp->waiting_count > 0, 'mk-quiet' => (int) $tp->waiting_count === 0])>{{ number_format((int) $tp->waiting_count) }}</span></td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>

    <div role="tabpanel" id="alerts-panel-notified" aria-labelledby="alerts-tab-notified" class="mk-panel" @if ($open !== 'notified') hidden @endif>
        @if ($notified->total() === 0)
            <section class="sheet" aria-label="Notified">
                <x-ui.empty icon="inbox" title="No emails sent yet" line="Each request answered when its product came back shows up here." />
            </section>
        @else
            <x-ui.table caption="Notified" phone="cards" class="table-marketing">
                <x-slot:head>
                    <tr><th>Customer</th><th>Product</th><th>Variant</th><th class="col-date">Asked</th><th class="col-date">Emailed</th></tr>
                </x-slot:head>
                @foreach ($notified as $item)
                    <tr>
                        <td class="is-wide" data-label="Customer">
                            {{ $item->name }}
                            <span class="rowsub mk-wrap">{{ $item->email }}</span>
                        </td>
                        <td data-label="Product">@if ($item->product){{ $item->product->name }}@else<span class="mk-quiet">Deleted</span>@endif</td>
                        <td data-label="Variant">@if ($item->variant){{ $item->variant->name }}@else<span class="mk-quiet">None</span>@endif</td>
                        <td class="col-date" data-label="Asked"><span class="mono">{{ $item->created_at->format('Y-m-d') }}</span></td>
                        <td class="col-date" data-label="Emailed"><span class="mono">{{ $item->notified_at?->format('Y-m-d H:i') }}</span></td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$notified->appends(['tab' => 'notified'])" :default="20" param="notified_per" />
        @endif
    </div>

    <div role="tabpanel" id="alerts-panel-template" aria-labelledby="alerts-tab-template" class="mk-panel pay-page" @if ($open !== 'template') hidden @endif>
        <x-ui.form id="stock-template-form" mode="beside" :action="route('admin.stock-notifications.update-template')" autocomplete="off">
            <x-ui.settings-sheet title="Email template">
                <x-ui.input name="subject" label="Subject" required maxlength="255" :value="$template?->subject ?? ''"
                    placeholder="{product_name} is back in stock" />
                <div class="set-sheet__pad">
                    <x-ui.field for="stock-template-body" label="Body" required :error="$bodyError" error-id="stock-template-body-error">
                        <textarea class="input textarea set-editor" id="stock-template-body" name="body" rows="12"
                            @if ($bodyError) aria-invalid="true" aria-describedby="stock-template-body-error" @endif>{{ old('body', $template?->body ?? '') }}</textarea>
                    </x-ui.field>
                </div>
            </x-ui.settings-sheet>
        </x-ui.form>

        <x-ui.settings-sheet title="Placeholders" line="Click one to copy it, then paste it into the subject or body." class="mk-gap">
            <div class="set-sheet__pad set-chips">
                @foreach ($placeholders as $ph)
                    <button type="button" class="btn btn--secondary btn--row mono" data-placeholder
                        x-data x-on:click="vCopy({{ \Illuminate\Support\Js::from($ph) }}).then(ok => { if (!ok) return; const t = $el.textContent; $el.textContent = 'Copied'; setTimeout(() => $el.textContent = t, 1500); })">{{ $ph }}</button>
                @endforeach
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Send a test" line="Uses the first product's real data, so every placeholder resolves to something." class="mk-gap">
            <div class="set-sheet__row" x-data="{ sending: false }">
                <span class="set-test__to">To <span class="mono">{{ auth()->user()->email }}</span></span>
                <button type="button" class="btn btn--secondary btn--row" x-bind:disabled="sending"
                    x-on:click="sending = true; vPost({{ \Illuminate\Support\Js::from(route('admin.stock-notifications.send-test')) }}).finally(() => sending = false)">
                    <span x-text="sending ? 'Sending…' : 'Send a test'">Send a test</span>
                </button>
            </div>
        </x-ui.settings-sheet>
    </div>

    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
        <script>
            tinymce.init({
                selector: '#stock-template-body',
                height: 350,
                menubar: false,
                plugins: 'lists link autolink code table',
                toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist | link table | removeformat code',
                content_style: 'body { font-family: Arial, Helvetica, sans-serif; font-size: 14px; }',
                branding: false,
                promotion: false,
                license_key: 'gpl',
                convert_urls: false,
                setup: function (editor) {
                    var form = document.getElementById('stock-template-form');
                    // The tidied body counts as loaded, so opening the tab does not mark the form changed.
                    editor.on('init', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: 'body' } }));
                    });
                    editor.on('input change undo redo', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new Event('input'));
                    });
                },
            });
        </script>
    @endpush
</x-admin.page>
