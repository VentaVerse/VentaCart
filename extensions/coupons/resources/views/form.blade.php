{{-- The coupon page, one view for adding a coupon ($coupon null) and for one coupon. A record
     editor: Save in the header and in the save bar, which says Discard on edit and Cancel on
     create. The main column holds the code and name, the discount, and the restrictions; the side
     column holds the status, who may use it and how often, and the dates it runs. Delete sits in
     the header's overflow menu, behind the kit's confirm.

     The type decides which discount fields show. Each restriction (products, categories, brands)
     is a set of chips with a search that asks the server; the chosen ids post as one JSON list
     per restriction. That hidden value is written by the server too, so the save bar's first
     reading of the form matches what the page later holds, and adding or removing a chip raises
     an input event so the bar sees the change. --}}
@php
    $creating = $coupon === null;
    $formId = 'coupon-form';
    $list = route('admin.coupons.index');
    $title = $creating ? 'New coupon' : $coupon->code;
    $saveLabel = $creating ? 'Create coupon' : 'Save';
    $failed = $errors->any();
    $type = (string) old('type', $coupon?->type ?? 'percent');
    $line = null;
    if (! $creating) {
        $uses = (int) $coupon->times_used;
        $line = match ($uses) { 0 => 'Not used yet.', 1 => 'Used once.', default => 'Used '.number_format($uses).' times.' };
    }
    $stamp = null;
    if (! $creating) {
        $stamp = '<span>ID <span class="mono">'.e((string) $coupon->id).'</span></span>';
        if (filled($coupon->source)) {
            $stamp .= '<span aria-hidden="true">&middot;</span><span>From '.e((string) $coupon->source).'</span>';
        }
        if ($coupon->created_at) {
            $stamp .= '<span aria-hidden="true">&middot;</span><span>Created <span class="mono">'.e($coupon->created_at->format('Y-m-d')).'</span></span>';
        }
        if ($coupon->updated_at) {
            $stamp .= '<span aria-hidden="true">&middot;</span><span>Updated <span class="mono">'.e($coupon->updated_at->format('Y-m-d')).'</span></span>';
        }
        $stamp = new \Illuminate\Support\HtmlString($stamp);
    }
    $pickers = [
        ['type' => 'product', 'label' => 'Products', 'one' => 'product', 'url' => route('admin.coupons.search-products'), 'hint' => 'Search by name or SKU'],
        ['type' => 'category', 'label' => 'Categories', 'one' => 'category', 'url' => route('admin.coupons.search-categories'), 'hint' => 'Search by name'],
        ['type' => 'brand', 'label' => 'Brands', 'one' => 'brand', 'url' => route('admin.coupons.search-brands'), 'hint' => 'Search by name'],
    ];
    $groupOptions = $customerGroups->mapWithKeys(fn ($g) => [(string) $g->id => $g->name])->all();
@endphp
<x-admin.page :title="$title" :line="$line" :stamp="$stamp" :trail="[['Coupons', $list]]" :styles="['resources/css/pages/marketing.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$coupon->code" id="coupon-more">
                <form method="POST" action="{{ route('admin.coupons.destroy', $coupon) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$coupon->code.'?'"
                        data-confirm-text="This permanently removes the coupon and its usage history. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.coupons.store') : route('admin.coupons.update', $coupon) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record pform--main-first" x-data="{ type: @js($type) }">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="coupon-code-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-code-title">Coupon</h2></div>
                    <div class="grid grid--2">
                        <x-ui.field for="code" label="Code" required help="Letters, numbers and hyphens. Saved in capitals." :error="$errors->first('code') ?: null" error-id="code-error">
                            <div class="mk-code" x-data="{
                                generate() {
                                    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
                                    let code = '';
                                    for (let i = 0; i < 10; i++) code += chars.charAt(Math.floor(Math.random() * chars.length));
                                    this.$refs.code.value = code;
                                    this.$refs.code.dispatchEvent(new Event('input', { bubbles: true }));
                                }
                            }">
                                <input class="input mono" type="text" id="code" name="code" x-ref="code" required maxlength="32"
                                    value="{{ old('code', $coupon?->code) }}"
                                    @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
                                <x-ui.button x-on:click="generate()">Generate</x-ui.button>
                            </div>
                        </x-ui.field>
                        <x-ui.input name="name" label="Name" required maxlength="128" :value="$coupon?->name" help="For you; customers see the code." />
                    </div>
                </section>

                <section class="sheet" aria-labelledby="coupon-discount-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-discount-title">Discount</h2></div>
                    <div class="grid grid--2">
                        <x-ui.select name="type" label="Type" required x-model="type" :value="$type"
                            :options="['percent' => 'Percentage discount', 'fixed' => 'Fixed amount discount', 'free_shipping' => 'Free shipping']" />
                        <div x-show="type !== 'free_shipping'" @if ($type === 'free_shipping') style="display: none" @endif>
                            @php $discountError = $errors->first('discount_value') ?: null; @endphp
                            <div class="field">
                                <span class="label"><label for="f-discount-value" x-text="type === 'percent' ? 'Discount (%)' : 'Discount amount'">{{ $type === 'percent' ? 'Discount (%)' : 'Discount amount' }}</label></span>
                                <input class="input mono num" type="number" id="f-discount-value" name="discount_value" step="0.01" min="0"
                                    value="{{ old('discount_value', $coupon?->discount_value) }}"
                                    @if ($discountError) aria-invalid="true" aria-describedby="f-discount-value-error" @endif>
                                @if ($discountError)
                                    <p class="field__error" id="f-discount-value-error"><x-ui.icon name="alert" />{{ $discountError }}</p>
                                @endif
                            </div>
                        </div>
                        <x-ui.input name="min_order_total" label="Minimum order total" type="number" step="0.01" min="0" mono num
                            :value="$coupon?->min_order_total" help="Leave blank for no minimum." />
                        <div x-show="type === 'percent'" @if ($type !== 'percent') style="display: none" @endif>
                            <x-ui.input name="max_discount" label="Largest discount" type="number" step="0.01" min="0" mono num
                                :value="$coupon?->max_discount" help="Caps a percent discount at this amount. Leave blank for no cap." />
                        </div>
                    </div>
                    <div class="mk-under">
                        <x-ui.switch name="free_shipping" label="Also grant free shipping" :checked="(bool) ($coupon?->free_shipping ?? false)" />
                        <p class="note note--under">Free shipping is given on top of the discount.</p>
                    </div>
                </section>

                <section class="sheet" aria-labelledby="coupon-restrictions-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-restrictions-title">Restrictions</h2></div>
                    <p class="note mk-lead">Left empty, the coupon applies to everything. Add entries and it applies only to those.</p>
                    @foreach ($pickers as $r)
                        @php
                            $chosen = array_values($restrictions[$r['type']] ?? []);
                            $ids = array_map(fn ($i) => (int) $i['id'], $chosen);
                            $fieldId = 'f-restrict-'.$r['type'];
                        @endphp
                        <div class="mk-pick" x-data="{
                                items: @js($chosen),
                                query: '',
                                results: [],
                                open: false,
                                searched: false,
                                async search() {
                                    if (this.query.trim().length < 2) { this.results = []; this.searched = false; return; }
                                    try {
                                        const res = await fetch(@js($r['url']) + '?q=' + encodeURIComponent(this.query.trim()), { headers: { Accept: 'application/json' } });
                                        this.results = res.ok ? await res.json() : [];
                                    } catch (e) {
                                        this.results = [];
                                    }
                                    this.searched = true;
                                    this.open = true;
                                },
                                changed() {
                                    this.$nextTick(() => this.$root.dispatchEvent(new Event('input', { bubbles: true })));
                                },
                                add(item) {
                                    if (! this.items.find(i => i.id === item.id)) this.items.push(item);
                                    this.query = '';
                                    this.results = [];
                                    this.open = false;
                                    this.searched = false;
                                    this.changed();
                                },
                                remove(id) {
                                    this.items = this.items.filter(i => i.id !== id);
                                    this.changed();
                                },
                            }">
                            <input type="hidden" name="restriction_{{ $r['type'] }}s" value="{{ json_encode($ids) }}" :value="JSON.stringify(items.map(i => i.id))">
                            <div class="field csearch" @click.outside="open = false">
                                <span class="label"><label for="{{ $fieldId }}">{{ $r['label'] }}</label></span>
                                <input class="input" id="{{ $fieldId }}" type="text" autocomplete="off" placeholder="{{ $r['hint'] }}"
                                    x-model="query" @input.debounce.300ms="search()" @focus="if (results.length) open = true" @keydown.escape="open = false"
                                    role="combobox" aria-controls="{{ $fieldId }}-options" aria-autocomplete="list" :aria-expanded="open && results.length > 0 ? 'true' : 'false'">
                                <ul class="menu csearch__list" id="{{ $fieldId }}-options" role="listbox" aria-label="{{ $r['label'] }}" x-show="open && results.length > 0" x-cloak>
                                    <template x-for="result in results" :key="result.id">
                                        <li role="option" :aria-selected="items.some(i => i.id === result.id) ? 'true' : 'false'">
                                            <button type="button" class="menu__item" :disabled="items.some(i => i.id === result.id)"
                                                @mousedown.prevent="add(result)" @keydown.enter.prevent="add(result)" x-text="result.label"></button>
                                        </li>
                                    </template>
                                </ul>
                                <p class="note note--under" x-show="open && searched && results.length === 0" x-cloak>No {{ $r['one'] }} matches.</p>
                            </div>
                            <ul class="cchips mk-chips" aria-label="Chosen {{ strtolower($r['label']) }}">
                                @foreach ($chosen as $item)
                                    <li class="cchip" x-show="false">
                                        <span class="cchip__path">{{ $item['label'] }}</span>
                                    </li>
                                @endforeach
                                <template x-for="item in items" :key="item.id">
                                    <li class="cchip">
                                        <span class="cchip__path" x-text="item.label"></span>
                                        <button type="button" class="vchip__x" :aria-label="'Remove ' + item.label" @click="remove(item.id)"><x-ui.icon name="x" /></button>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    @endforeach
                </section>
            </div>

            <aside class="pform__side" aria-label="Status, use and dates">
                <section class="sheet card" aria-labelledby="coupon-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-status-title">Status</h2></div>
                    <x-ui.switch name="is_active" label="Active" :checked="(bool) ($coupon?->is_active ?? true)" />
                    <p class="note note--under">An inactive coupon cannot be applied at checkout.</p>
                </section>

                <section class="sheet card" aria-labelledby="coupon-use-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-use-title">Who and how often</h2></div>
                    <div class="stack">
                        <x-ui.select name="customer_eligibility" label="Who can use it" required :value="$coupon?->customer_eligibility ?? 'all'"
                            :options="['all' => 'Everyone', 'logged_in' => 'Signed-in customers', 'guest' => 'Guests only']" />
                        <x-ui.select name="customer_group_id" label="Customer group" placeholder="All groups"
                            :options="$groupOptions" :value="$coupon?->customer_group_id" />
                        <x-ui.input name="usage_limit" label="Total uses" type="number" min="1" step="1" mono num
                            :value="$coupon?->usage_limit" help="Leave blank for no limit." />
                        <x-ui.input name="usage_per_customer" label="Uses per customer" type="number" min="1" step="1" mono num
                            :value="$coupon?->usage_per_customer" help="Leave blank for no limit." />
                    </div>
                </section>

                <section class="sheet card" aria-labelledby="coupon-dates-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="coupon-dates-title">Dates</h2></div>
                    <div class="stack">
                        <x-ui.input name="date_start" label="Starts" type="date" mono :value="$coupon?->date_start?->format('Y-m-d')" help="Leave blank to start now." />
                        <x-ui.input name="date_end" label="Ends" type="date" mono :value="$coupon?->date_end?->format('Y-m-d')" help="Leave blank to run with no end." />
                    </div>
                </section>
            </aside>
        </div>
    </form>
</x-admin.page>
