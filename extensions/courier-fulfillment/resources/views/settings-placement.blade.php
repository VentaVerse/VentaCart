{{-- Status Mapping: each order status with the queue tab it sits in, whether reaching it emails
     the customer, and how many orders hold it. Statuses not placed yet come first, with Suggest
     tabs filling their empty selects from each row's suggestion without saving. One form, saved
     from the header or the save bar. --}}
@php
    $formId = 'placement-form';
    // The empty value is a real choice, and its label says the one thing that is not obvious:
    // an unplaced status's orders still show, in the All tab.
    $options = ['' => 'No tab (shown in All only)'] + $placementNames;
    $emailTip = 'An order reaching this status emails the customer by itself: from fulfillment, courier updates, payments, and API calls that do not say. By hand on the order page, you decide.';
    $sections = [];
    if ($unplaced->isNotEmpty()) {
        $sections[] = ['Not placed', 'Order statuses no tab shows yet.', $unplaced, true];
    }
    $sections[] = ['Placed', 'Order statuses with a tab of their own.', $placed, false];
@endphp
<x-courier-fulfillment::space title="Status mapping" active="status-mapping">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.fulfillment.settings.placement.update')" autocomplete="off">
        @foreach ($sections as [$sheetTitle, $sheetLine, $rows, $isUnplaced])
            <x-ui.settings-sheet :title="$sheetTitle" :line="$sheetLine" :id="'sheet-'.\Illuminate\Support\Str::slug($sheetTitle)">
                @if ($isUnplaced && $rows->contains(fn ($row) => $row['suggestion'] !== null))
                    <x-slot:tools>
                        <button type="button" class="btn btn--secondary btn--row" data-suggest-tabs
                            onclick="this.closest('form').querySelectorAll('select[data-suggested]').forEach(function (s) { if (!s.value) { s.value = s.dataset.suggested; s.dispatchEvent(new Event('change', { bubbles: true })); } })">Suggest tabs</button>
                    </x-slot:tools>
                @endif
                @if ($rows->isEmpty())
                    <div class="set-sheet__pad"><p class="note">No order status is placed yet.</p></div>
                @else
                    <div class="tscroll">
                        <table class="table fq-place">
                            <caption class="sr-only">{{ $sheetTitle }}</caption>
                            <thead>
                                <tr>
                                    <th>Order status</th>
                                    <th>Tab</th>
                                    <th><span class="label">Email customer <button type="button" class="help" data-tip="{{ $emailTip }}" aria-label="About Email customer">?</button></span></th>
                                    <th class="num">Orders</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr>
                                        <td>{{ $row['name'] }}</td>
                                        <td>
                                            <select name="placements[{{ $row['id'] }}]" class="select select--row"
                                                @if ($isUnplaced && $row['suggestion']) data-suggested="{{ $row['suggestion'] }}" @endif
                                                aria-label="Tab for {{ $row['name'] }}">
                                                @foreach ($options as $value => $label)
                                                    <option value="{{ $value }}" @selected($isUnplaced ? $value === '' : $value === $row['placement'])>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <label class="checkcell">
                                                <input type="checkbox" class="check" name="notify[{{ $row['id'] }}]" value="1" @checked($row['notifies'])
                                                    aria-label="Email the customer when an order moves to {{ $row['name'] }}">
                                            </label>
                                        </td>
                                        <td class="num"><span class="mono">{{ number_format($row['orders']) }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.settings-sheet>
        @endforeach
    </x-ui.form>
</x-courier-fulfillment::space>
