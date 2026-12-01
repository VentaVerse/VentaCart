{{-- One special price row, drawn for each entry of specials on the Specials & Discounts tab. The
     dates post in two halves, a date and an optional time, in store time. One root element, as an
     Alpine loop needs. --}}
<tr data-price-row>
    <td data-label="Price" class="pcell-price">
        <div class="pprice">
            <div class="field">
                <select class="select select--row" x-model="special.price_type" :name="'specials[' + sIndex + '][price_type]'" aria-label="Price type">
                    <option value="percent">% off</option>
                    <option value="fixed">Fixed price</option>
                </select>
            </div>
            <div class="field">
                <div class="affix affix--row">
                    <input class="input input--row mono num" type="number" min="0" step="0.01" x-model="special.value"
                        :name="'specials[' + sIndex + '][value]'" aria-label="Amount">
                    <span class="affix__part" aria-hidden="true" x-text="special.price_type === 'percent' ? '%' : storeSymbol"></span>
                </div>
            </div>
        </div>
        <p class="stock-warn" x-show="notBelowRegular(special)" x-cloak>Not below the regular price, so buyers will not see it.</p>
    </td>
    <td data-label="Starts" class="pdate">
        <div class="field"><input class="input input--row mono" type="date" x-model="special.date_start" :name="'specials[' + sIndex + '][date_start]'" aria-label="Start date"></div>
        <div class="field"><input class="input input--row mono" type="time" x-model="special.time_start" :name="'specials[' + sIndex + '][time_start]'"
            aria-label="Start time (empty: start of the day)" title="Empty: start of the day"></div>
        <p class="note note--under" x-show="!special.date_start">Starts as soon as you save</p>
    </td>
    <td data-label="Ends" class="pdate">
        <div class="field"><input class="input input--row mono" type="date" x-model="special.date_end" :name="'specials[' + sIndex + '][date_end]'" aria-label="End date" aria-required="true"></div>
        <div class="field"><input class="input input--row mono" type="time" x-model="special.time_end" :name="'specials[' + sIndex + '][time_end]'"
            aria-label="End time (empty: end of the day)" title="Empty: end of the day"></div>
    </td>
    <td data-label="Status" class="pstatus">
        <span class="badge" x-show="specialStatus(special)" :class="specialStatus(special) === 'On now' ? 'badge--good' : 'badge--neutral'" x-text="specialStatus(special)"></span>
    </td>
    <td class="col-menu" data-label="">
        <x-ui.button variant="ghost" size="row" icon="x" class="rm prm" aria-label="Remove this special price" x-on:click="specials.splice(sIndex, 1); touch()"><span class="prm__text">Remove</span></x-ui.button>
    </td>
</tr>
