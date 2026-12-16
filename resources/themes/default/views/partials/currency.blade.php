{{-- The currency prices are shown in, when the store has more than one. $vCompact shows the code alone (header); the menu on small screens has the names. --}}
@if (($currencies ?? collect())->count() > 1)
    <label class="currency">
        <span @class(['sr' => $vCompact ?? false])>Currency</span>
        <select data-currency>
            @foreach ($currencies as $vCurrency)
                <option value="{{ $vCurrency->code }}" @selected($vCurrency->code === $activeCurrency?->code)>{{ ($vCompact ?? false) ? $vCurrency->code : $vCurrency->code . ' ' . $vCurrency->name }}</option>
            @endforeach
        </select>
        <svg class="i" aria-hidden="true"><use href="#i-down"/></svg>
    </label>
@endif
