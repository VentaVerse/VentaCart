{{-- Order statuses, in the settings pane: every status as an editable row, saved together from
     the header or the save bar, and a short form to add a status under the list. Each row says
     whether the status deducts stock (stock leaves inventory at it, and comes back when an order
     moves to a status without it), counts as revenue, lets the customer cancel (and the status a
     cancellation changes to), its tone, its place in the list, and whether it is the default; the
     default is a radio, so exactly one status holds it. A row's menu holds Delete, behind the
     kit's confirm; the default status has none. --}}
@php
    $formId = 'statuses-form';
    $addId = 'status-add-form';
    $defaultId = $statuses->firstWhere('is_default', true)?->id;
    $rowsFailed = $errors->has('rows') || $errors->has('rows.*') || $errors->has('default_id');
    $addFailed = $errors->hasAny(['name', 'sort_order', 'tone', 'deducts_stock', 'counts_as_revenue', 'is_default']);
    $tones = \App\Support\StatusTone::LABELS;
@endphp
<x-admin.settings-shell active="order-statuses">
    @if ($statuses->isNotEmpty())
        <x-slot:actions>
            <x-ui.save-actions :form="$formId" />
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" />
        </x-slot:savebar>
    @endif
    @if ($rowsFailed || $addFailed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @if ($statuses->isEmpty())
        <section class="sheet" aria-label="Order statuses">
            <x-ui.empty icon="list" title="No order statuses yet" line="A status says where an order is. Add the first one below." />
        </section>
    @else
        <x-ui.form :id="$formId" mode="supplied" method="PUT" :action="route('admin.order-statuses.update-all')" autocomplete="off" class="set-wide">
            <x-ui.table caption="Order statuses" phone="cards" :rows="false" class="table-statuses">
                <x-slot:head>
                    <tr>
                        <th>Status</th>
                        <th class="col-flag">Deducts stock <button type="button" class="help" data-tip="Stock leaves inventory at this status. Orders reaching a status without it get their stock returned." aria-label="About Deducts stock: Stock leaves inventory at this status. Orders reaching a status without it get their stock returned.">?</button></th>
                        <th class="col-flag">Counts as revenue <button type="button" class="help" data-tip="Orders with no status never count, whatever this is set to." aria-label="About Counts as revenue: Orders with no status never count, whatever this is set to.">?</button></th>
                        <th class="col-cancel">Customer may cancel <button type="button" class="help" data-tip="A customer can cancel their own order from their account while it sits on this status. Turn it on, then choose the status the order changes to." aria-label="About Customer may cancel: A customer can cancel their own order from their account while it sits on this status. Turn it on, then choose the status the order changes to.">?</button></th>
                        <th class="col-tone">Tone <button type="button" class="help" data-tip="The color of this status in the customer's account: Attention for not paid yet, In progress while it moves, Done when it is over, Stopped when it went wrong." aria-label="About Tone: the color of this status in the customer's account.">?</button></th>
                        <th class="num col-sort">Sort</th>
                        <th class="col-default">Default</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($statuses as $status)
                    @php
                        $id = (int) $status->getKey();
                        $cancelOn = (bool) old('rows.'.$id.'.customer_can_cancel', $status->customer_can_cancel);
                        $cancelTo = (string) old('rows.'.$id.'.customer_cancel_status_id', $status->customer_cancel_status_id);
                        $cancelError = $errors->first('rows.'.$id.'.customer_cancel_status_id') ?: null;
                        $tone = (string) old('rows.'.$id.'.tone', $status->tone);
                    @endphp
                    <tr data-status="{{ $id }}">
                        <td class="is-wide" data-label="Status">
                            <x-ui.input :name="'rows['.$id.'][name]'" :id="'status-'.$id.'-name'" :value="$status->name" size="row" required maxlength="255" aria-label="Status name" />
                        </td>
                        <td class="col-flag" data-label="Deducts stock">
                            <label class="switch">
                                <input type="hidden" name="rows[{{ $id }}][deducts_stock]" value="0">
                                <input type="checkbox" role="switch" name="rows[{{ $id }}][deducts_stock]" value="1" @checked(old('rows.'.$id.'.deducts_stock', $status->deducts_stock)) aria-label="{{ $status->name }} deducts stock">
                                <span class="switch__track" aria-hidden="true"></span>
                            </label>
                        </td>
                        <td class="col-flag" data-label="Counts as revenue">
                            <label class="switch">
                                <input type="hidden" name="rows[{{ $id }}][counts_as_revenue]" value="0">
                                <input type="checkbox" role="switch" name="rows[{{ $id }}][counts_as_revenue]" value="1" @checked(old('rows.'.$id.'.counts_as_revenue', $status->counts_as_revenue)) aria-label="{{ $status->name }} counts as revenue">
                                <span class="switch__track" aria-hidden="true"></span>
                            </label>
                        </td>
                        {{-- The switch and where a cancellation goes sit together: turning the switch
                             on asks for the destination. --}}
                        <td class="col-cancel" data-label="Customer may cancel" x-data="{ on: @js($cancelOn) }">
                            <label class="switch">
                                <input type="hidden" name="rows[{{ $id }}][customer_can_cancel]" value="0">
                                <input type="checkbox" role="switch" name="rows[{{ $id }}][customer_can_cancel]" value="1" x-model="on" @checked($cancelOn) aria-label="{{ $status->name }} customer may cancel">
                                <span class="switch__track" aria-hidden="true"></span>
                            </label>
                            <label class="cancel-to" @unless ($cancelOn) hidden @endunless x-bind:hidden="!on">
                                <span class="cancel-to__label">Change to</span>
                                <select class="select select--row" name="rows[{{ $id }}][customer_cancel_status_id]" x-bind:disabled="!on"
                                    aria-label="{{ $status->name }}: status a customer cancellation changes to"
                                    @if ($cancelError) aria-invalid="true" aria-describedby="status-{{ $id }}-cancel-error" @endif>
                                    <option value="">Choose a status</option>
                                    @foreach ($statuses as $other)
                                        @continue($other->id === $status->id)
                                        <option value="{{ $other->id }}" @selected($cancelTo === (string) $other->id)>{{ $other->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if ($cancelError)
                                <p class="field__error" id="status-{{ $id }}-cancel-error" x-show="on"><x-ui.icon name="alert" />{{ $cancelError }}</p>
                            @endif
                        </td>
                        <td class="col-tone" data-label="Tone">
                            <select class="select select--row" name="rows[{{ $id }}][tone]" aria-label="{{ $status->name }} tone">
                                @foreach ($tones as $value => $label)
                                    <option value="{{ $value }}" @selected($tone === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="num col-sort" data-label="Sort">
                            <x-ui.input :name="'rows['.$id.'][sort_order]'" :id="'status-'.$id.'-sort'" type="number" :value="$status->sort_order" size="row" mono num min="0" :aria-label="$status->name.' sort order'" />
                        </td>
                        <td class="col-default" data-label="Default">
                            <input class="radio" type="radio" name="default_id" value="{{ $id }}" @checked((string) old('default_id', $defaultId) === (string) $id) aria-label="{{ $status->name }} is the default status">
                        </td>
                        <td class="col-menu" data-label="">
                            @unless ($status->is_default)
                                <x-ui.row-menu :label="'Actions for '.$status->name" :id="'status-menu-'.$id">
                                    <x-ui.menu-item icon="trash" type="submit" danger :form="'status-delete-'.$id"
                                        :data-confirm="'Delete '.$status->name.'?'"
                                        data-confirm-text="Orders using this status keep their history; the status becomes unavailable for new changes."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </x-ui.row-menu>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.form>

        {{-- The row menus' own forms, outside the table's form. --}}
        @foreach ($statuses as $status)
            @unless ($status->is_default)
                <form id="status-delete-{{ $status->getKey() }}" method="POST" action="{{ route('admin.order-statuses.destroy', $status) }}" hidden>
                    @csrf
                    @method('DELETE')
                </form>
            @endunless
        @endforeach
    @endif

    <x-ui.form :id="$addId" mode="beside" :action="route('admin.order-statuses.store')" save-label="Add status" save-variant="secondary" autocomplete="off" class="set-add">
        <x-ui.settings-sheet title="Add status" id="status-add-title">
            <x-ui.input name="name" id="add-status-name" label="Name" required maxlength="255" placeholder="Quality Check" />
            <x-ui.input name="sort_order" id="add-status-sort" type="number" label="Sort" min="0" value="0" mono />
            <x-ui.select name="tone" id="add-status-tone" label="Tone" :options="$tones" />
            <x-ui.switch name="deducts_stock" id="add-status-deducts" label="Deducts stock" />
            <x-ui.switch name="counts_as_revenue" id="add-status-revenue" label="Counts as revenue" />
            <x-ui.switch name="is_default" id="add-status-default" label="Default" />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
