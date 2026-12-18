{{-- One line of the cart panel, inside an x-for that names it `line` (as the server presents it). --}}
<li class="cart-panel-line" :class="{ 'is-off': isOff(line), 'is-short': line.state === 'short', 'is-new': line.id === newId, 'is-unticked': !isOff(line) && !line.selected, 'is-removing': isRemoving(line) }" :data-line="line.id">
    <label class="cart-check">
        <input type="checkbox" :data-fk="'tick-' + line.id" :disabled="!line.selectable" x-effect="$el.checked = line.selected" @change="tick(line, $event.target.checked)">
        <span class="sr" x-text="'Select ' + line.name"></span>
    </label>
    <template x-if="line.url">
        <a class="cart-panel-thumb" :href="line.url" tabindex="-1" aria-hidden="true">
            <template x-if="line.image_url"><img :src="line.image_url" alt="" width="64" height="64"></template>
            <template x-if="!line.image_url"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
        </a>
    </template>
    <template x-if="!line.url">
        <span class="cart-panel-thumb" aria-hidden="true">
            <template x-if="line.image_url"><img :src="line.image_url" alt="" width="64" height="64"></template>
            <template x-if="!line.image_url"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
        </span>
    </template>
    <div class="cart-panel-info">
        <div class="cart-panel-top">
            <template x-if="line.url"><a class="cart-panel-name" :href="line.url" x-text="line.name"></a></template>
            <template x-if="!line.url"><p class="cart-panel-name" x-text="line.name"></p></template>
            <button class="cart-remove" type="button" :data-fk="'remove-' + line.id" @click="remove(line)" :class="{ 'is-busy': isRemoving(line) }" :aria-busy="isRemoving(line) ? 'true' : null" :aria-label="'Remove ' + line.name + (line.variant_label ? ', ' + line.variant_label : '')"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
        </div>
        <p class="cart-panel-meta" x-show="line.variant_label" x-text="line.variant_label"></p>
        <template x-if="line.state === 'ok' || line.state === 'short'">
            <div class="cart-panel-buy">
                <p class="cart-flag is-warn" x-show="line.note || lineWarning(line)" x-text="lineWarning(line) || line.note"></p>
                <div class="cart-panel-row">
                    <div class="qty">
                        <button type="button" :data-fk="'minus-' + line.id" @click="stepLine(line, -1)" :disabled="line.quantity <= 1" :aria-label="'Decrease quantity of ' + line.name"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
                        <input type="number" min="1" :max="line.max !== null ? Math.max(line.max, line.quantity) : null" inputmode="numeric" :value="line.quantity" :data-fk="'qty-' + line.id" @change="setLineQty(line, $event.target.value)" :aria-label="'Quantity of ' + line.name">
                        <button type="button" :data-fk="'plus-' + line.id" @click="stepLine(line, 1)" :disabled="plusDisabled(line)" :aria-label="'Increase quantity of ' + line.name"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
                    </div>
                    <p class="cart-panel-total" x-text="money(line.line_total)"></p>
                </div>
            </div>
        </template>
        <template x-if="line.state !== 'ok' && line.state !== 'short'">
            <div class="cart-panel-buy">
                <p class="cart-panel-meta" x-text="money(line.price)"></p>
                <p class="cart-flag" x-text="line.note"></p>
            </div>
        </template>
    </div>
</li>
