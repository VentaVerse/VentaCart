{{-- One special row, and the template for a new one (__i__ for its key). Its key is the one it
     was posted under, so the errors the rules and the writer key under it land here. The dates
     post in two halves, a date and an optional time; their errors are keyed starts_at and
     ends_at. $blank marks the page's spare row, which the script hides until Add is pressed. --}}
@php
    $p = "specials[{$i}]";
    $key = "specials.{$i}";
    $rowError = $errors->first($key) ?: null;
    $warning = isset($row['id']) ? ($warnings['specials'][$row['id']] ?? null) : null;
    // A posted id no option holds (a group or Variation deleted since): shown as deleted, and
    // posted again by the hidden box, so the row is refused again rather than widened.
    $staleGroup = $row['customer_group_id'] !== '' && $row['customer_group_id'] !== null && ! array_key_exists((string) $row['customer_group_id'], $pricing['groups'])
        ? '(deleted group #'.$row['customer_group_id'].')' : null;
    $staleVariation = ($row['variation_id'] ?? '') !== '' && ($row['variation_id'] ?? null) !== null
        && ! array_key_exists((string) $row['variation_id'], $pricing['variations']) ? '(deleted Variation #'.$row['variation_id'].')' : null;
    // A field's own message goes on the row's note line, under the whole row, so no message
    // widens a cell or splits a date from its time; the box stays marked and points to it.
    $rowId = 'f-'.trim(preg_replace('/[^A-Za-z0-9]+/', '-', $p), '-');
    $fieldErrors = [];
    foreach (['customer_group_id', 'variation_id', 'price_type', 'value', 'starts_at', 'ends_at'] as $field) {
        if (($message = $errors->first($key.'.'.$field)) !== '') {
            $fieldErrors[$field] = $message;
        }
    }
    $bad = fn (string $field): ?string => isset($fieldErrors[$field]) ? 'true' : null;
    $about = fn (string $field): ?string => isset($fieldErrors[$field]) ? $rowId.'-'.$field.'-error' : null;
    $empty = fn (string $field): ?string => filled(old($key.'.'.$field, $row[$field] ?? null)) ? null : '';
    $invalid = $rowError !== null || $fieldErrors !== [] || $staleGroup !== null || $staleVariation !== null;
@endphp
<tr data-price-row @if ($blank ?? false) data-price-blank @endif @class(['is-invalid' => $invalid])>
    <td data-label="Customer group" @class(['pstale' => $staleGroup !== null])>
        @if ($pricing['variations'] === [] && $staleVariation !== null)<input type="hidden" name="{{ $p }}[variation_id]" value="{{ $row['variation_id'] }}">@endif
        @if ($staleGroup !== null)<input type="hidden" name="{{ $p }}[customer_group_id]" value="{{ $row['customer_group_id'] }}">@endif
        <x-ui.select size="row" :name="$p.'[customer_group_id]'" :options="['' => 'Every group'] + $pricing['groups']" :value="$row['customer_group_id']" :stale="$staleGroup" :error="false" :aria-invalid="$staleGroup !== null || isset($fieldErrors['customer_group_id']) ? 'true' : null" :aria-describedby="$about('customer_group_id')" aria-label="Customer group" />
    </td>
    @if ($pricing['variations'] !== [])
        <td data-label="Variation">
            @if ($staleVariation !== null)<input type="hidden" name="{{ $p }}[variation_id]" value="{{ $row['variation_id'] }}">@endif
            <x-ui.select size="row" :name="$p.'[variation_id]'" :options="['' => 'Every Variation'] + $pricing['variations']" :value="$row['variation_id']" :stale="$staleVariation" :error="false" :aria-invalid="$staleVariation !== null || isset($fieldErrors['variation_id']) ? 'true' : null" :aria-describedby="$about('variation_id')" aria-label="Variation" />
        </td>
    @endif
    <td data-label="Price" class="pcell-price">
        <div class="pprice">
            <x-ui.select size="row" :name="$p.'[price_type]'" :options="\App\Support\Pricing\Http\PricingForm::PRICE_TYPES" :value="$row['price_type'] ?? 'fixed'" :error="false" :aria-invalid="$bad('price_type')" :aria-describedby="$about('price_type')" aria-label="Price type" data-price-type />
            <x-ui.input size="row" :name="$p.'[value]'" :value="$row['value']" :suffix="(string) ($units[(string) old($key.'.price_type', $row['price_type'] ?? 'fixed')] ?? '')" mono num inputmode="decimal" :error="false" :aria-invalid="$bad('value')" :aria-describedby="$about('value')" aria-label="Value" data-price-value />
        </div>
    </td>
    <td data-label="Starts" class="pdate">
        <x-ui.input size="row" type="date" :name="$p.'[starts_date]'" :value="$row['starts_date']" mono :data-empty="$empty('starts_date')" :error="false" :aria-invalid="$bad('starts_at')" :aria-describedby="$about('starts_at')" aria-label="Start date" />
        <x-ui.input size="row" type="time" :name="$p.'[starts_time]'" :value="$row['starts_time']" mono :data-empty="$empty('starts_time')" :aria-invalid="$bad('starts_at')" aria-label="Start time" :step="strlen((string) $row['starts_time']) > 5 ? '1' : null" />
    </td>
    <td data-label="Ends" class="pdate">
        <x-ui.input size="row" type="date" :name="$p.'[ends_date]'" :value="$row['ends_date']" mono :data-empty="$empty('ends_date')" aria-label="End date" :required="(bool) \App\Support\Pricing\PriceModels::specialEndRequired()" :error="false" :aria-invalid="$bad('ends_at')" :aria-describedby="$about('ends_at')" />
        <x-ui.input size="row" type="time" :name="$p.'[ends_time]'" :value="$row['ends_time']" mono :data-empty="$empty('ends_time')" :aria-invalid="$bad('ends_at')" aria-label="End time" :step="strlen((string) $row['ends_time']) > 5 ? '1' : null" />
    </td>
    <td data-label="Status" class="pstatus">
        @if (($row['status'] ?? null) !== null)
            <x-ui.badge :state="$row['status']['state']" data-price-status>{{ $row['status']['text'] }}</x-ui.badge>
        @endif
    </td>
    <td class="col-menu" data-label="">
        @if ($editable)
            <x-ui.button variant="ghost" size="row" icon="x" class="rm prm" aria-label="Remove this special" data-price-remove hidden><span class="prm__text">Remove</span></x-ui.button>
        @endif
    </td>
</tr>
@php($hiddenVariation = $pricing['variations'] === [] && $staleVariation !== null)
@if ($rowError !== null || $fieldErrors !== [] || $warning !== null || $hiddenVariation)
    <tr @class(['prow-note', 'prow-note--bad' => $rowError !== null || $fieldErrors !== [] || $hiddenVariation]) data-price-note>
        <td colspan="{{ $pricing['variations'] !== [] ? 7 : 6 }}">
            @if ($rowError !== null)<p class="field__error"><x-ui.icon name="alert" />{{ $rowError }}</p>@endif
            @foreach ($fieldErrors as $field => $message)
                <p class="field__error" id="{{ $rowId }}-{{ $field }}-error"><x-ui.icon name="alert" />{{ $message }}</p>
            @endforeach
            @if ($hiddenVariation)<p class="field__error" data-price-stale><x-ui.icon name="alert" />{{ $staleVariation }}</p>@endif
            @if ($warning !== null)<p class="stock-warn" data-price-warning>{{ $warning }}</p>@endif
        </td>
    </tr>
@endif
