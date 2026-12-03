{{-- A method's weight tiers, edited as rows: from and to in kilograms and the cost. Lives inside
     an Alpine scope holding rates, addRate() and changed() (which tells the save bar a row came
     or went). $prefix is the field name the rows post under; $costLabel names the cost column. --}}
<div class="wb-tiers">
    <div class="wb-tiers__head">
        <span class="label">Weight tiers</span>
        <button type="button" class="btn btn--secondary btn--row" @click="addRate()"><x-ui.icon name="plus" />Add tier</button>
    </div>
    <template x-if="rates.length > 0">
        <div class="wb-tiers__rows">
            <div class="wb-tier wb-tier--head" aria-hidden="true">
                <span>From (kg)</span><span>To (kg)</span><span>{{ $costLabel }}</span><span></span>
            </div>
            <template x-for="(rate, i) in rates" :key="i">
                <div class="wb-tier">
                    <input type="number" :name="'{{ $prefix }}['+i+'][weight_from]'" x-model="rate.weight_from" step="0.001" min="0" aria-label="Weight from (kg)" class="input input--row mono num">
                    <input type="number" :name="'{{ $prefix }}['+i+'][weight_to]'" x-model="rate.weight_to" step="0.001" min="0" aria-label="Weight to (kg)" class="input input--row mono num">
                    <input type="number" :name="'{{ $prefix }}['+i+'][cost]'" x-model="rate.cost" step="0.01" min="0" aria-label="{{ $costLabel }}" class="input input--row mono num">
                    <button type="button" class="btn btn--ghost btn--row btn--icon" @click="rates.splice(i, 1); changed()" aria-label="Remove tier"><x-ui.icon name="x" /></button>
                </div>
            </template>
        </div>
    </template>
    <template x-if="rates.length === 0">
        <p class="note">No tiers yet. The method quotes nothing until a tier covers the cart's weight.</p>
    </template>
</div>
