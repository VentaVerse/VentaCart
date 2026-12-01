{{-- The Specials & Discounts tab: the product's specials, its quantity discounts and what each
     customer group pays now (pricing::pays). Its rows post with the product form and save with
     the product, through PricingWriter, replacing every row of the product. Each list carries
     one spare row; without the page script it is a row to fill in, and a row whose boxes are all
     cleared is dropped on save. The script (price-rows.js) adds and removes rows instead.

     The including page passes:
       $pricing   PricingForm::build()
       $editable  whether the user may change the rows; when not, the boxes sit in a disabled
                  fieldset under a "Read only" banner, so nothing of the tab is posted
       $cameBack  whether the form came back with errors (warnings show only on stored rows)
       $symbol    the currency symbol beside a fixed price

     Each list is an editing table whose rows turn into cards when its sheet is too narrow for
     the table. A list with no rows shows its empty state in place of the table. --}}
@use('App\Support\Pricing\Http\PricingForm')
@php
    $hasVariations = $pricing['variations'] !== [];
    // The writer's warnings, by list and stored row id, so they show only on a page drawn from the stored rows.
    $warnings = $cameBack ? [] : (array) session('pricing_warnings', []);
    $listErrors = [];
    foreach (['pricing', 'specials', 'discounts'] as $listKey) {
        array_push($listErrors, ...$errors->get($listKey));
    }
    $nextKey = fn (array $rows): int => $rows === [] ? 0 : max(array_map('intval', array_keys($rows))) + 1;
    $blankSpecial = ['variation_id' => '', 'customer_group_id' => '', 'price_type' => 'fixed', 'value' => '', 'starts_date' => '', 'starts_time' => '', 'ends_date' => '', 'ends_time' => '', 'status' => null];
    $blankDiscount = ['variation_id' => '', 'customer_group_id' => '', 'min_quantity' => '', 'price_type' => 'fixed', 'value' => ''];
    $specialBlankKey = $nextKey($pricing['specials']);
    $discountBlankKey = $nextKey($pricing['discounts']);
    // The unit beside a Value box, by price type; the page script swaps it when the type changes.
    $units = ['fixed' => (string) $symbol, 'percent' => '%'];
    $specialsHelp = 'A sale price for a set time; when it ends, the price goes back on its own. Every group means every buyer. Dates are store time ('.$pricing['timezone'].'): an empty start begins at once, and a date with no time covers the whole day.';
    $discountsHelp = 'An always-on price for buyers of at least a quantity. A buyer gets the lowest price their group and quantity reach.';
@endphp
<fieldset class="pform-lock" @disabled(! $editable) data-pricing>
    <legend class="sr-only">Specials and discounts</legend>
    @if ($editable)
        <input type="hidden" name="{{ PricingForm::MARKER }}" value="1">
        {{-- The stored rows this page was drawn from: a list posted back unchanged is not written,
             and a changed one is refused if the stored rows changed since. --}}
        <input type="hidden" name="{{ PricingForm::WAS }}" value="{{ $pricing['was'] }}">
    @else
        <x-ui.banner state="info" data-pricing-locked>Read only</x-ui.banner>
    @endif
    @if ($listErrors !== [])
        <x-ui.banner state="bad">
            @foreach (array_unique($listErrors) as $message)
                <p class="ptab__error" data-price-list-error>{{ $message }}</p>
            @endforeach
        </x-ui.banner>
    @endif

    <section class="sheet sheet--flush plist" aria-labelledby="product-specials-title" data-price-list="specials" data-next-key="{{ $specialBlankKey + 1 }}" data-price-units="{{ json_encode($units) }}">
        <div class="sheet__head">
            <h2 class="sheet__title" id="product-specials-title">Specials</h2>
            <span class="help" tabindex="0" role="img" data-tip="{{ $specialsHelp }}" aria-label="About specials: {{ $specialsHelp }}">?</span>
            @if ($editable)
                <div class="sheet__tools">
                    <x-ui.button size="row" icon="plus" data-price-add="specials" hidden>Add a special</x-ui.button>
                </div>
            @endif
        </div>
        <div class="plist__rows">
            <table @class(['table', 'table--edit', 'ptable', 'ptable--specials', 'ptable--varied' => $hasVariations])>
                <caption class="sr-only">Specials</caption>
                <thead>
                    <tr>
                        <th>Customer group</th>
                        @if ($hasVariations)<th>Variation</th>@endif
                        <th>Price</th>
                        <th>Starts <span class="ptable__zone">{{ $pricing['timezone'] }}</span></th>
                        <th>Ends <span class="ptable__zone">{{ $pricing['timezone'] }}</span></th>
                        <th>Status</th>
                        <th class="col-menu"><span class="sr-only">Remove</span></th>
                    </tr>
                </thead>
                <tbody data-price-rows>
                    @foreach ($pricing['specials'] as $i => $row)
                        @include('pricing::special-row', ['i' => $i, 'row' => $row, 'blank' => false])
                    @endforeach
                    @if ($editable)
                        @include('pricing::special-row', ['i' => $specialBlankKey, 'row' => $blankSpecial, 'blank' => true])
                    @endif
                </tbody>
            </table>
        </div>
        <x-ui.empty icon="receipt" title="No specials" class="empty--flush plist__empty" data-price-empty :hidden="$editable || $pricing['specials'] !== []" />
        @if ($editable)
            <template data-price-template>
                @include('pricing::special-row', ['i' => '__i__', 'row' => $blankSpecial, 'blank' => false])
            </template>
        @endif
    </section>

    <section class="sheet sheet--flush plist" aria-labelledby="product-discounts-title" data-price-list="discounts" data-next-key="{{ $discountBlankKey + 1 }}" data-price-units="{{ json_encode($units) }}">
        <div class="sheet__head">
            <h2 class="sheet__title" id="product-discounts-title">Quantity discounts</h2>
            <span class="help" tabindex="0" role="img" data-tip="{{ $discountsHelp }}" aria-label="About quantity discounts: {{ $discountsHelp }}">?</span>
            @if ($editable)
                <div class="sheet__tools">
                    <x-ui.button size="row" icon="plus" data-price-add="discounts" hidden>Add a discount</x-ui.button>
                </div>
            @endif
        </div>
        <div class="plist__rows">
            <table @class(['table', 'table--edit', 'ptable', 'ptable--discounts', 'ptable--varied' => $hasVariations])>
                <caption class="sr-only">Quantity discounts</caption>
                <thead>
                    <tr>
                        <th>Customer group</th>
                        @if ($hasVariations)<th>Variation</th>@endif
                        <th class="num pqty">Minimum quantity</th>
                        <th>Price</th>
                        <th class="col-menu"><span class="sr-only">Remove</span></th>
                    </tr>
                </thead>
                <tbody data-price-rows>
                    @foreach ($pricing['discounts'] as $i => $row)
                        @include('pricing::discount-row', ['i' => $i, 'row' => $row, 'blank' => false])
                    @endforeach
                    @if ($editable)
                        @include('pricing::discount-row', ['i' => $discountBlankKey, 'row' => $blankDiscount, 'blank' => true])
                    @endif
                </tbody>
            </table>
        </div>
        <x-ui.empty icon="receipt" title="No discounts" class="empty--flush plist__empty" data-price-empty :hidden="$editable || $pricing['discounts'] !== []" />
        @if ($editable)
            <template data-price-template>
                @include('pricing::discount-row', ['i' => '__i__', 'row' => $blankDiscount, 'blank' => false])
            </template>
        @endif
    </section>
</fieldset>

@include('pricing::pays')
