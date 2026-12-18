{{-- The variation window: a dialog on wide screens, a sheet from the bottom on phones. Drawn from GET cart/{line}/variations. --}}
<dialog class="cart-sheet" data-cart-sheet aria-labelledby="cart-sheet-title" @cancel.prevent="closeSheet()" @click="if ($event.target === $el) closeSheet()" @keydown.tab="trapTab($event)">
    <template x-if="sheet">
        <div class="cart-sheet-in">
            <div class="cart-sheet-head">
                <span class="cart-sheet-grab" aria-hidden="true"></span>
                <button class="icon-btn" type="button" data-sheet-close @click="closeSheet()" aria-label="Close"><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
            </div>
            <div class="cart-sheet-body">
                <div class="cart-sheet-prod">
                    <span class="cart-sheet-thumb">
                        <template x-if="sheetImage"><img :src="sheetImage" alt="" width="96" height="96"></template>
                    </span>
                    <div>
                        <h2 class="cart-sheet-name" id="cart-sheet-title" x-text="sheet.data.name"></h2>
                        <p class="cart-sheet-price" x-text="money(sheetPrice)"></p>
                        <p class="stock" :class="{ 'is-out': sheetStock.level === 'out', 'is-none': sheetStock.level === 'none', 'is-low': sheetStock.level === 'low' }" role="status">
                            <span class="stock-dot"></span><b x-text="sheetStock.text"></b>
                        </p>
                    </div>
                </div>
                <template x-for="type in sheet.data.types" :key="type.id">
                    <fieldset class="opt">
                        <legend><bdi x-text="type.name"></bdi> <span x-text="chosenName(type)"></span></legend>
                        <div class="pills">
                            <template x-for="value in type.values" :key="value.id">
                                <label class="pill" :class="{ 'is-out': !valueAvailable(type.id, value.id) }">
                                    <input type="radio" :name="'cart-opt-' + type.id" :value="value.id"
                                           x-effect="$el.checked = isChosen(type.id, value.id)"
                                           :disabled="!valueAvailable(type.id, value.id) && !isChosen(type.id, value.id)"
                                           @change="choose(type.id, value.id)">
                                    <span x-text="value.name"></span><em class="sr" x-show="!valueAvailable(type.id, value.id)"> (sold out)</em>
                                </label>
                            </template>
                        </div>
                    </fieldset>
                </template>
                <p class="notice notice-error cart-sheet-error" role="alert" x-show="sheet.error" x-text="sheet.error"></p>
            </div>
            <div class="cart-sheet-foot">
                <button class="btn btn-primary btn-block" type="button" :disabled="!canConfirm" :class="{ 'is-busy': sheet.saving }" :aria-busy="sheet.saving ? 'true' : null" @click="confirmSheet()">Confirm</button>
            </div>
        </div>
    </template>
</dialog>
