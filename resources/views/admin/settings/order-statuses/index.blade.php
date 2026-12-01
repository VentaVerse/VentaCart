<x-admin.settings-shell title="Order statuses" active="order-statuses" :kit="false">
    <div class="v-head">
        <div class="v-head__body">
            <h1 class="v-head__title">Order statuses</h1>
            <p class="v-head__standing">The status flow, and what each status does to stock and revenue.</p>
        </div>
    </div>

    <div class="v-settle">
        {{-- Always-editable rows are ONE save scope (the doctrine): every
             field rides the save bar's single submit, and the default is
             a radio so exactly one status holds it. Deletes stay record
             actions through the confirm's own form. --}}
        <x-admin.form :action="route('admin.order-statuses.update-all')" method="PUT">
            <x-admin.panel title="Statuses" flush>
                <div class="v-tablewrap">
                    <table class="v-table v-table--tight">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th><span class="v-namerow">Deducts stock <x-admin.help text="Stock leaves inventory at this status. Orders reaching a status without it get their stock returned." /></span></th>
                                <th><span class="v-namerow">Counts as revenue <x-admin.help text="Orders with no status never count, whatever this is set to." /></span></th>
                                <th><span class="v-namerow">Customer may cancel <x-admin.help text="A customer can cancel their own order from their account while it sits on this status. Turn it on, then choose the status the order changes to." /></span></th>
                                <th><span class="v-namerow">Tone <x-admin.help text="The colour of this status in the customer's account: Attention for not paid yet, In progress while it moves, Done when it is over, Stopped when it went wrong." /></span></th>
                                <th>Sort</th>
                                <th>Default</th>
                                <th class="v-cell-act"><span class="v-sr">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($statuses as $status)
                                <tr>
                                    <td class="v-cell-name">
                                        <input type="text" name="rows[{{ $status->id }}][name]" value="{{ old('rows.'.$status->id.'.name', $status->name) }}" required maxlength="255"
                                               aria-label="Status name" class="v-control">
                                    </td>
                                    <td>
                                        <label class="v-toggle">
                                            <input type="hidden" name="rows[{{ $status->id }}][deducts_stock]" value="0">
                                            <input type="checkbox" name="rows[{{ $status->id }}][deducts_stock]" value="1" @checked(old('rows.'.$status->id.'.deducts_stock', $status->deducts_stock))
                                                   aria-label="{{ $status->name }} deducts stock">
                                            <span class="v-toggle__track" aria-hidden="true"></span>
                                        </label>
                                    </td>
                                    <td>
                                        <label class="v-toggle">
                                            <input type="hidden" name="rows[{{ $status->id }}][counts_as_revenue]" value="0">
                                            <input type="checkbox" name="rows[{{ $status->id }}][counts_as_revenue]" value="1" @checked(old('rows.'.$status->id.'.counts_as_revenue', $status->counts_as_revenue))
                                                   aria-label="{{ $status->name }} counts as revenue">
                                            <span class="v-toggle__track" aria-hidden="true"></span>
                                        </label>
                                    </td>
                                    @php
                                        $vCancelOn = (bool) old('rows.'.$status->id.'.customer_can_cancel', $status->customer_can_cancel);
                                        $vCancelTo = (string) old('rows.'.$status->id.'.customer_cancel_status_id', $status->customer_cancel_status_id);
                                        $vCancelErr = 'rows.'.$status->id.'.customer_cancel_status_id';
                                    @endphp
                                    {{-- The switch and where a cancellation goes sit together:
                                         turning the switch on asks for the destination. --}}
                                    <td class="v-cell-cancel" x-data="{ on: @js($vCancelOn) }">
                                        <div class="v-cancelto">
                                            <label class="v-toggle">
                                                <input type="hidden" name="rows[{{ $status->id }}][customer_can_cancel]" value="0">
                                                <input type="checkbox" name="rows[{{ $status->id }}][customer_can_cancel]" value="1" x-model="on" @checked($vCancelOn)
                                                       aria-label="{{ $status->name }} customer may cancel">
                                                <span class="v-toggle__track" aria-hidden="true"></span>
                                            </label>
                                            <label class="v-cancelto__to" x-show="on" @unless ($vCancelOn) x-cloak @endunless>
                                                <span class="v-cancelto__label">Change to</span>
                                                <select name="rows[{{ $status->id }}][customer_cancel_status_id]" :disabled="!on"
                                                        aria-label="{{ $status->name }}: status a customer cancellation changes to"
                                                        class="v-control v-select v-w-cancelto @error($vCancelErr) is-invalid @enderror">
                                                    <option value="">Choose a status</option>
                                                    @foreach ($statuses as $other)
                                                        @continue($other->id === $status->id)
                                                        <option value="{{ $other->id }}" @selected($vCancelTo === (string) $other->id)>{{ $other->name }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        </div>
                                        @error($vCancelErr)
                                            <span class="v-field__error" x-show="on">{{ $message }}</span>
                                        @enderror
                                    </td>
                                    <td>
                                        <select name="rows[{{ $status->id }}][tone]" aria-label="{{ $status->name }} tone" class="v-control v-select v-w-tone">
                                            @foreach (\App\Support\StatusTone::LABELS as $tone => $label)
                                                <option value="{{ $tone }}" @selected(old('rows.'.$status->id.'.tone', $status->tone) === $tone)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="rows[{{ $status->id }}][sort_order]" value="{{ old('rows.'.$status->id.'.sort_order', $status->sort_order) }}" min="0"
                                               aria-label="{{ $status->name }} sort order" class="v-control v-mono v-w-sort">
                                    </td>
                                    <td>
                                        <label class="v-check">
                                            <input type="radio" name="default_id" value="{{ $status->id }}" @checked(old('default_id', $statuses->firstWhere('is_default', true)?->id) == $status->id)
                                                   aria-label="{{ $status->name }} is the default status">
                                        </label>
                                    </td>
                                    <td class="v-cell-act">
                                        @unless ($status->is_default)
                                            <button type="button" class="v-btn v-btn--danger v-btn--sm" @click="$dispatch('v-confirm', 'delete-status-{{ $status->id }}')">Delete</button>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.panel>
        </x-admin.form>

        @foreach ($statuses as $status)
            @unless ($status->is_default)
                <x-admin.confirm name="delete-status-{{ $status->id }}" title="Delete {{ $status->name }}?"
                    message="Orders using this status keep their history; the status becomes unavailable for new changes."
                    confirm="Delete" :action="route('admin.order-statuses.destroy', $status)" method="DELETE" />
            @endunless
        @endforeach

        <x-admin.panel title="Add status">
            <form method="POST" action="{{ route('admin.order-statuses.store') }}" class="v-addrow v-addrow--3">
                @csrf
                <x-admin.field name="name" label="Name" required>
                    <input type="text" name="name" required placeholder="Quality Check" class="v-control">
                </x-admin.field>
                <x-admin.field name="sort_order" label="Sort">
                    <input type="number" name="sort_order" min="0" value="0" class="v-control v-mono">
                </x-admin.field>
                <x-admin.field name="tone" label="Tone">
                    <select name="tone" class="v-control v-select">
                        @foreach (\App\Support\StatusTone::LABELS as $tone => $label)
                            <option value="{{ $tone }}" @selected(old('tone') === $tone)>{{ $label }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <div class="v-addrow__opts">
                    <label class="v-toggle" title="Stock leaves inventory at this status. Orders reaching a status without it get their stock returned.">
                        <input type="hidden" name="deducts_stock" value="0">
                        <input type="checkbox" name="deducts_stock" value="1">
                        <span class="v-toggle__track" aria-hidden="true"></span>
                        Deducts stock
                    </label>
                    <label class="v-toggle" title="Orders with no status never count, whatever this is set to.">
                        <input type="hidden" name="counts_as_revenue" value="0">
                        <input type="checkbox" name="counts_as_revenue" value="1">
                        <span class="v-toggle__track" aria-hidden="true"></span>
                        Counts as revenue
                    </label>
                    <label class="v-check">
                        <input type="checkbox" name="is_default" value="1">
                        Default
                    </label>
                    <button type="submit" class="v-btn v-btn--primary">Add status</button>
                </div>
            </form>
        </x-admin.panel>
    </div>
</x-admin.settings-shell>
