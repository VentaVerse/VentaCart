{{-- One weight-based method, for adding one ($method null) and for one on file. A record under a
     link back to Weight Based: its names, order and Active, its weight tiers, and the geo zones
     and customer groups it quotes for. Save in the header and the save bar, Delete in the
     overflow menu behind the kit's confirm. The fields post as before. --}}
@php
    $creating = $method === null;
    $formId = 'weight-method-form';
    $list = route('admin.shipping-settings.weight-based');
    $title = $creating ? 'New weight-based method' : ($method->admin_name ?: $method->name);
    $saveLabel = $creating ? 'Create method' : 'Save';
    $failed = $errors->any();
    $storeSymbol = (string) app(\App\Services\ThemeService::class)->getDefaultCurrency()?->symbol;
    $costLabel = $storeSymbol !== '' ? "Cost ({$storeSymbol})" : 'Cost';
    $ratesData = old('rates', []);
    if (empty($ratesData) && $method?->rates) {
        $ratesData = $method->rates->map(fn ($r) => ['weight_from' => $r->weight_from, 'weight_to' => $r->weight_to, 'cost' => $r->cost])->toArray();
    }
    $selectedGeoZones = collect(old('geo_zone_ids', $method?->geoZones?->pluck('id')->toArray() ?? []))->map(fn ($v) => (int) $v)->all();
    $selectedGroups = collect(old('customer_group_ids', $method?->customerGroups?->pluck('id')->toArray() ?? []))->map(fn ($v) => (int) $v)->all();
@endphp
<x-admin.page :title="$title" :trail="[['Weight Based', $list]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="weight-method-more">
                <form method="POST" action="{{ route('admin.weight-based-methods.destroy', $method) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="All weight tiers for this method are removed."
                        data-confirm-label="Delete method">Delete</x-ui.menu-item>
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

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off" class="pay-page"
          action="{{ $creating ? route('admin.weight-based-methods.store') : route('admin.weight-based-methods.update', $method) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif
          x-data="{
              rates: @js($ratesData),
              addRate() {
                  const last = this.rates.length > 0 ? this.rates[this.rates.length - 1] : null;
                  this.rates.push({
                      weight_from: last ? last.weight_to : '0.000',
                      weight_to: last ? (parseFloat(last.weight_to) + 5).toFixed(3) : '5.000',
                      cost: last ? last.cost : '0.00',
                  });
                  this.changed();
              },
              changed() { this.$nextTick(() => this.$root.dispatchEvent(new Event('change'))); },
          }">
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Method">
            <x-ui.input name="admin_name" label="Admin name" :value="$method?->admin_name" help="Never shown to customers. Blank copies the checkout name." />
            <x-ui.input name="name" label="Checkout name" required :value="$method?->name" />
            <x-ui.input name="sort_order" type="number" label="Sort order" mono :value="$method?->sort_order ?? 0" />
            <x-ui.switch name="is_active" label="Active" :checked="(bool) ($method?->is_active ?? true)" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Weight tiers" line="The method quotes nothing until a tier covers the cart's weight.">
            <div class="set-sheet__pad">
                @include('shipping-weight-based::partials.tiers', ['prefix' => 'rates', 'costLabel' => $costLabel])
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Where it quotes" line="None checked quotes for every zone or every customer.">
            <div class="set-sheet__pad">
                <div class="grid grid--2">
                    <fieldset class="wb-checks">
                        <legend class="label">Geo zones</legend>
                        @forelse ($geoZones as $zone)
                            <x-ui.checkbox name="geo_zone_ids[]" :value="$zone->id" :label="$zone->name" :checked="in_array($zone->id, $selectedGeoZones, true)" />
                        @empty
                            <p class="note">No geo zones configured.</p>
                        @endforelse
                    </fieldset>
                    <fieldset class="wb-checks">
                        <legend class="label">Customer groups</legend>
                        @foreach ($customerGroups as $group)
                            <x-ui.checkbox name="customer_group_ids[]" :value="$group->id" :label="$group->name" :checked="in_array($group->id, $selectedGroups, true)" />
                        @endforeach
                    </fieldset>
                </div>
            </div>
        </x-ui.settings-sheet>
    </form>
</x-admin.page>
