{{-- The Specials & Discounts tab: the product's special prices, its discounts and what each
     customer group pays now. The rows post with the product form as specials[] and discounts[]
     and are saved with the product. A list with no rows shows its empty state in place of its
     table; the explanations sit behind the "?" beside each title. --}}
@php
    $specialErrors = [];
    $discountErrors = [];
    foreach ($errors->messages() as $key => $messages) {
        if ($key === 'specials' || str_starts_with((string) $key, 'specials.')) {
            $specialErrors[] = $messages[0];
        } elseif ($key === 'discounts' || str_starts_with((string) $key, 'discounts.')) {
            $discountErrors[] = $messages[0];
        }
    }
    $specialsHelp = 'A sale price for every buyer, for a set time. When it ends, the price goes back on its own. Dates are store time ('.$storeZone.'): an empty start begins as soon as you save, and a date with no time covers the whole day.';
    $discountsHelp = 'Always-on prices for one customer group or all of them, from a minimum quantity. A buyer pays the lowest discount their group and quantity reach.';
    $paysHelp = 'The lowest of the regular price, a special price that is on now, and the buyer\'s group discount for one item. Under each group, or under a price, is the rule that set it.';
@endphp
<section class="sheet sheet--flush plist" aria-labelledby="product-specials-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-specials-title">Special price</h2>
        <span class="help" tabindex="0" role="img" data-tip="{{ $specialsHelp }}" aria-label="About special prices: {{ $specialsHelp }}">?</span>
        <div class="sheet__tools">
            <x-ui.button size="row" icon="plus" x-on:click="addSpecial(); touch()">Add a special price</x-ui.button>
        </div>
    </div>
    @if ($specialErrors !== [])
        <div class="plist__errors" role="alert">
            @foreach (array_unique($specialErrors) as $message)
                <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
            @endforeach
        </div>
    @endif
    <div class="plist__rows">
        <table class="table table--edit ptable ptable--specials">
            <caption class="sr-only">Special prices</caption>
            <thead>
                <tr>
                    <th>Price</th>
                    <th>Starts <span class="ptable__zone">{{ $storeZone }}</span></th>
                    <th>Ends <span class="ptable__zone">{{ $storeZone }}</span> <span class="req" aria-hidden="true">*</span></th>
                    <th>Status</th>
                    <th class="col-menu"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(special, sIndex) in specials" :key="sIndex">
                    @include('admin.catalog.products.pricing-special')
                </template>
            </tbody>
        </table>
    </div>
    <x-ui.empty icon="receipt" title="No special price" class="empty--flush" x-show="specials.length === 0" />
</section>

<section class="sheet sheet--flush plist" aria-labelledby="product-discounts-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-discounts-title">Discounts</h2>
        <span class="help" tabindex="0" role="img" data-tip="{{ $discountsHelp }}" aria-label="About discounts: {{ $discountsHelp }}">?</span>
        <div class="sheet__tools">
            <x-ui.button size="row" icon="plus" x-on:click="addDiscount(); touch()">Add a discount</x-ui.button>
        </div>
    </div>
    @if ($discountErrors !== [])
        <div class="plist__errors" role="alert">
            @foreach (array_unique($discountErrors) as $message)
                <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
            @endforeach
        </div>
    @endif
    <div class="plist__rows">
        <table class="table table--edit ptable ptable--discounts">
            <caption class="sr-only">Discounts</caption>
            <thead>
                <tr>
                    <th>Customer group</th>
                    <th class="num pqty">Minimum quantity</th>
                    <th>Price</th>
                    <th class="col-menu"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(discount, dIndex) in discounts" :key="dIndex">
                    @include('admin.catalog.products.pricing-discount')
                </template>
            </tbody>
        </table>
    </div>
    <x-ui.empty icon="receipt" title="No discounts" class="empty--flush" x-show="discounts.length === 0" />
</section>

<section class="sheet sheet--flush" aria-labelledby="product-pays-title" data-price-summary>
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-pays-title">What buyers pay now</h2>
        <span class="help" tabindex="0" role="img" data-tip="{{ $paysHelp }}" aria-label="About what buyers pay now: {{ $paysHelp }}">?</span>
        <div class="sheet__tools" x-show="variations.length > 0" x-cloak>
            <x-ui.button variant="ghost" size="row" x-on:click="openTab('variations')">Edit Variations</x-ui.button>
        </div>
    </div>
    <div class="tscroll tscroll--edge" tabindex="0" role="region" aria-label="What buyers pay now">
        <table class="table table--pin-first ppays" :class="payColumns.length === 1 && 'ppays--single'">
            <caption class="sr-only">What buyers pay now</caption>
            <thead>
                <tr>
                    <th scope="col">Customer group</th>
                    <template x-for="(col, cIndex) in payColumns" :key="cIndex">
                        <th scope="col" x-text="col.name"></th>
                    </template>
                </tr>
            </thead>
            <tbody>
                <tr class="ppays__regular">
                    <th scope="row">Regular price</th>
                    <template x-for="(col, cIndex) in payColumns" :key="cIndex">
                        <td class="num"><span class="ppays__paid mono" x-text="money(col.regular)"></span></td>
                    </template>
                </tr>
                <template x-for="row in payRows" :key="row.id">
                    <tr>
                        <th scope="row">
                            <span class="ppays__who" x-text="row.name"></span>
                            <span class="ppays__sub" x-show="row.rule"><span class="badge badge--good" x-text="ruleName(row.rule)"></span></span>
                        </th>
                        <template x-for="(cell, cIndex) in row.cells" :key="cIndex">
                            <td class="num">
                                <span class="ppays__paid mono" x-text="money(cell.price)"></span>
                                <span class="ppays__was" x-show="cell.price < cell.regular">
                                    <s class="mono"><span class="sr-only">Regular price </span><span x-text="money(cell.regular)"></span></s>
                                    <span class="badge badge--good" x-show="!row.rule" x-text="ruleName(cell.rule)"></span>
                                </span>
                            </td>
                        </template>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>
