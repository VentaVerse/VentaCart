{{-- Currencies, in the settings pane: every currency as an editable row (name, symbol, rate, on)
     saved together from the header or the save bar, each row's menu for Make default and Delete,
     and a short form to add a currency under the list. Make default is its own action because it
     recalculates every rate against the new default. The default currency's rate is always 1 and
     it is always on, so those two controls are locked on its row. --}}
@php
    $defaultCurrency = $currencies->firstWhere('is_default', true);
    $formId = 'currencies-form';
    $addId = 'currency-add-form';
    $line = 'Every rate is read against '.($defaultCurrency?->code ?? 'the default').', which sits at 1.';
    $rowsFailed = $errors->has('rows') || $errors->has('rows.*');
    $addFailed = $errors->hasAny(['code', 'name', 'symbol', 'rate']);
@endphp
<x-admin.settings-shell active="currencies" :line="$line">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.theme.currencies.fetch-rates') }}">
            @csrf
            <x-ui.button type="submit">Fetch latest rates</x-ui.button>
        </form>
        @if ($currencies->isNotEmpty())
            <x-ui.save-actions :form="$formId" />
        @endif
    </x-slot:actions>
    @if ($currencies->isNotEmpty())
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" />
        </x-slot:savebar>
    @endif
    @if ($rowsFailed || $addFailed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @if ($currencies->isEmpty())
        <section class="sheet" aria-label="Currencies">
            <x-ui.empty icon="wallet" title="No currencies yet" line="A currency is a unit shoppers may see prices in. Add one below." />
        </section>
    @else
        <x-ui.form :id="$formId" mode="supplied" method="PUT" :action="route('admin.theme.currencies.update-all')" autocomplete="off">
            <x-ui.table caption="Currencies" phone="cards" :rows="false" class="table-currencies">
                <x-slot:head>
                    <tr>
                        <th>Currency</th>
                        <th>Name</th>
                        <th class="col-symbol">Symbol</th>
                        <th class="num col-rate">Rate</th>
                        <th class="col-status">On</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($currencies as $cur)
                    @php $id = (int) $cur->getKey(); @endphp
                    <tr data-currency="{{ $cur->code }}" @class(['is-off' => ! $cur->is_enabled])>
                        <td class="who is-wide" data-label="">
                            <span class="who__line">
                                <span class="mono who__name">{{ $cur->code }}</span>
                                @if ($cur->is_default)<x-ui.badge state="info" data-default>Default</x-ui.badge>@endif
                            </span>
                        </td>
                        <td data-label="Name">
                            <x-ui.input :name="'rows['.$id.'][name]'" :id="'cur-'.$id.'-name'" :value="$cur->name" size="row" required maxlength="255" :aria-label="$cur->code.' name'" />
                        </td>
                        <td class="col-symbol" data-label="Symbol">
                            <x-ui.input :name="'rows['.$id.'][symbol]'" :id="'cur-'.$id.'-symbol'" :value="$cur->symbol" size="row" required maxlength="10" :aria-label="$cur->code.' symbol'" />
                        </td>
                        <td class="num col-rate" data-label="Rate">
                            <x-ui.input :name="'rows['.$id.'][rate]'" :id="'cur-'.$id.'-rate'" type="number" :value="$cur->rate" size="row" mono num required
                                step="0.000001" min="0.000001" :readonly="$cur->is_default"
                                :title="$cur->is_default ? 'Base currency: its rate is always 1.' : 'Units of '.$cur->code.' per 1 '.($defaultCurrency?->code ?? 'base unit')"
                                :aria-label="$cur->code.' rate'" />
                        </td>
                        <td class="col-status" data-label="On">
                            <label class="switch">
                                <input type="hidden" name="rows[{{ $id }}][is_enabled]" value="{{ $cur->is_default ? '1' : '0' }}">
                                @if ($cur->is_default)
                                    <input type="checkbox" role="switch" checked disabled aria-label="{{ $cur->code }} on (the default is always on)">
                                @else
                                    <input type="checkbox" role="switch" name="rows[{{ $id }}][is_enabled]" value="1" aria-label="{{ $cur->code }} on"
                                        @checked(old('rows.'.$id.'.is_enabled', $cur->is_enabled))>
                                @endif
                                <span class="switch__track" aria-hidden="true"></span>
                            </label>
                        </td>
                        <td class="col-menu" data-label="">
                            @unless ($cur->is_default)
                                <x-ui.row-menu :label="'Actions for '.$cur->code" :id="'currency-menu-'.$id">
                                    <x-ui.menu-item icon="check-circle" type="submit" :form="'cur-default-'.$id">Make default</x-ui.menu-item>
                                    <hr class="menu__sep">
                                    <x-ui.menu-item icon="trash" type="submit" danger :form="'cur-delete-'.$id"
                                        :data-confirm="'Delete '.$cur->code.'?'"
                                        :data-confirm-text="$cur->name.' is removed from the storefront switcher and from checkout. Prices already stored in it are unaffected.'"
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </x-ui.row-menu>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.form>

        {{-- The row menus' own forms, outside the table's form. --}}
        @foreach ($currencies as $cur)
            @unless ($cur->is_default)
                <form id="cur-default-{{ $cur->getKey() }}" method="POST" action="{{ route('admin.theme.currencies.update', $cur) }}" hidden>
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="name" value="{{ $cur->name }}">
                    <input type="hidden" name="symbol" value="{{ $cur->symbol }}">
                    <input type="hidden" name="rate" value="{{ $cur->rate }}">
                    <input type="hidden" name="is_default" value="1">
                    <input type="hidden" name="is_enabled" value="1">
                </form>
                <form id="cur-delete-{{ $cur->getKey() }}" method="POST" action="{{ route('admin.theme.currencies.destroy', $cur) }}" hidden>
                    @csrf
                    @method('DELETE')
                </form>
            @endunless
        @endforeach
    @endif

    <x-ui.form :id="$addId" mode="beside" :action="route('admin.theme.currencies.store')" save-label="Add currency" save-variant="secondary" autocomplete="off" class="set-add">
        <x-ui.settings-sheet title="Add currency" id="currency-add-title" line="Its rate is how many of it make 1 of the default.">
            <x-ui.input name="code" id="add-code" label="Code" maxlength="3" required placeholder="USD" mono class="set-upper" />
            <x-ui.input name="name" id="add-name" label="Name" required maxlength="255" placeholder="US Dollar" />
            <x-ui.input name="symbol" id="add-symbol" label="Symbol" maxlength="10" required placeholder="$" />
            <x-ui.input name="rate" id="add-rate" type="number" label="Rate" step="0.000001" min="0.000001" required placeholder="0.018" mono />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
