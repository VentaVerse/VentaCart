{{-- Weight Based, the extension's page: its methods priced by cart weight, each a sheet with its
     zones, groups, tier count and status, opened in place to edit its names, order, Active, geo
     zones, customer groups and weight tiers. Every method saves together from the header or the
     save bar. Each method's menu opens it on its own page, duplicates it, or deletes it behind
     the kit's confirm. New method and the extension's own actions sit in the header. --}}
@php
    $formId = 'weight-methods-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('shipping-weight-based');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $storeSymbol = (string) app(\App\Services\ThemeService::class)->getDefaultCurrency()?->symbol;
    $costLabel = $storeSymbol !== '' ? "Cost ({$storeSymbol})" : 'Cost';
@endphp
<x-admin.page title="Weight Based" line="Methods priced by cart weight. One save commits every method below." :trail="[['Shipping', route('admin.shipping-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        @if ($weightMethods->isNotEmpty())
            <x-ui.button type="submit" :form="$formId">Save</x-ui.button>
        @endif
        <x-ui.button variant="primary" icon="plus" :href="route('admin.weight-based-methods.create')">New method</x-ui.button>
    </x-slot:actions>
    @if ($weightMethods->isNotEmpty())
        <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>
    @endif

    @if ($weightMethods->isEmpty())
        <section class="sheet" aria-label="Weight-based methods">
            <x-ui.empty icon="truck" title="No weight-based methods yet" line="A method quotes by the cart's weight, in tiers." />
        </section>
    @else
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.weight-based-methods.bulk-update') }}" autocomplete="off" data-save-mode="page" class="wb-list">
            @csrf
            @method('PUT')
            @foreach ($weightMethods as $wm)
                @php $label = $wm->admin_name ?: $wm->name; @endphp
                <section class="sheet wb-method" aria-labelledby="wb-{{ $wm->id }}-title" data-weight-method="{{ $wm->id }}" x-data="{
                        open: false,
                        rates: @js($wm->rates->map(fn ($r) => ['weight_from' => $r->weight_from, 'weight_to' => $r->weight_to, 'cost' => $r->cost])),
                        addRate() {
                            const last = this.rates.length > 0 ? this.rates[this.rates.length - 1] : null;
                            this.rates.push({
                                weight_from: last ? last.weight_to : '0.000',
                                weight_to: last ? (parseFloat(last.weight_to) + 5).toFixed(3) : '5.000',
                                cost: last ? last.cost : '0.00',
                            });
                            this.changed();
                        },
                        changed() { this.$nextTick(() => this.$root.closest('form').dispatchEvent(new Event('change'))); },
                    }">
                    <div class="wb-method__head">
                        <div class="wb-method__about">
                            <h2 class="sheet__title" id="wb-{{ $wm->id }}-title">{{ $label }}</h2>
                            <span class="rowsub">
                                {{ $wm->geoZones->isNotEmpty() ? $wm->geoZones->pluck('name')->implode(', ') : 'All zones' }},
                                {{ $wm->customerGroups->isNotEmpty() ? $wm->customerGroups->pluck('name')->implode(', ') : 'all groups' }},
                                {{ $wm->rates_count }} {{ \Illuminate\Support\Str::plural('tier', $wm->rates_count) }}
                            </span>
                        </div>
                        <x-ui.badge :state="$wm->is_active ? 'good' : 'neutral'">{{ $wm->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
                        <button type="button" class="btn btn--secondary btn--row" @click="open = !open" :aria-expanded="open ? 'true' : 'false'" aria-controls="wb-{{ $wm->id }}-body">
                            <span x-text="open ? 'Close' : 'Edit'">Edit</span>
                        </button>
                        <x-ui.row-menu :label="'Actions for '.$label" :id="'wb-menu-'.$wm->id">
                            <x-ui.menu-item icon="pencil" :href="route('admin.weight-based-methods.edit', $wm)">Open on its page</x-ui.menu-item>
                            <x-ui.menu-item icon="copy" type="submit" :form="'duplicate-wm-'.$wm->id">Duplicate</x-ui.menu-item>
                            <hr class="menu__sep">
                            <x-ui.menu-item icon="trash" type="submit" danger :form="'delete-wm-'.$wm->id"
                                :data-confirm="'Delete '.$label.'?'"
                                data-confirm-text="All weight tiers for this method are removed."
                                data-confirm-label="Delete method">Delete</x-ui.menu-item>
                        </x-ui.row-menu>
                    </div>

                    <div x-show="open" x-cloak class="wb-method__body stack" id="wb-{{ $wm->id }}-body">
                        <div class="grid grid--3">
                            <x-ui.input :name="'methods['.$wm->id.'][admin_name]'" :id="'wb-'.$wm->id.'-admin'" label="Admin name" :value="$wm->admin_name"
                                placeholder="Internal reference" help="Never shown to customers." />
                            <x-ui.input :name="'methods['.$wm->id.'][name]'" :id="'wb-'.$wm->id.'-name'" label="Checkout name" required :value="$wm->name" />
                            <x-ui.input :name="'methods['.$wm->id.'][sort_order]'" :id="'wb-'.$wm->id.'-sort'" type="number" label="Sort order" mono :value="$wm->sort_order" />
                        </div>
                        <x-ui.switch :name="'methods['.$wm->id.'][is_active]'" :id="'wb-'.$wm->id.'-active'" label="Active" :checked="(bool) $wm->is_active" />

                        <div class="grid grid--2">
                            <fieldset class="wb-checks">
                                <legend class="label">Geo zones <button type="button" class="help" data-tip="None checked quotes for every zone." aria-label="About Geo zones">?</button></legend>
                                @forelse ($geoZones as $zone)
                                    <x-ui.checkbox :name="'methods['.$wm->id.'][geo_zone_ids][]'" :value="$zone->id" :label="$zone->name" :checked="$wm->geoZones->contains('id', $zone->id)" />
                                @empty
                                    <p class="note">No geo zones.</p>
                                @endforelse
                            </fieldset>
                            <fieldset class="wb-checks">
                                <legend class="label">Customer groups <button type="button" class="help" data-tip="None checked quotes for every customer." aria-label="About Customer groups">?</button></legend>
                                @foreach ($customerGroups as $group)
                                    <x-ui.checkbox :name="'methods['.$wm->id.'][customer_group_ids][]'" :value="$group->id" :label="$group->name" :checked="$wm->customerGroups->contains('id', $group->id)" />
                                @endforeach
                            </fieldset>
                        </div>

                        @include('shipping-weight-based::partials.tiers', ['prefix' => 'methods['.$wm->id.'][rates]', 'costLabel' => $costLabel])
                    </div>
                </section>
            @endforeach
        </form>

        {{-- Delete and duplicate cannot live inside the bulk form: forms do not nest. --}}
        @foreach ($weightMethods as $wm)
            <form id="duplicate-wm-{{ $wm->id }}" method="POST" action="{{ route('admin.weight-based-methods.duplicate', $wm) }}" hidden>@csrf</form>
            <form id="delete-wm-{{ $wm->id }}" method="POST" action="{{ route('admin.weight-based-methods.destroy', $wm) }}" hidden>@csrf @method('DELETE')</form>
        @endforeach
    @endif
</x-admin.page>
