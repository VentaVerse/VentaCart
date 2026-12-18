{{-- One line of the cart, inside an x-for that names it `line` (as the server presents it). --}}
<li class="cart-line" :class="{ 'is-off': isOff(line), 'is-short': line.state === 'short', 'is-flash': flashId === line.id, 'is-removing': isRemoving(line) }" :data-line="line.id">
    <label class="cart-check">
        <input type="checkbox" :data-fk="'tick-' + line.id" :disabled="!line.selectable" x-effect="$el.checked = line.selected" @change="tick(line, $event.target.checked)">
        <span class="sr" x-text="'Select ' + line.name"></span>
    </label>
    <template x-if="line.url">
        <a class="cart-thumb" :href="line.url" tabindex="-1" aria-hidden="true">
            <template x-if="line.image_url"><img :src="line.image_url" alt="" width="96" height="96" loading="lazy"></template>
            <template x-if="!line.image_url"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
        </a>
    </template>
    <template x-if="!line.url">
        <span class="cart-thumb" aria-hidden="true">
            <template x-if="line.image_url"><img :src="line.image_url" alt="" width="96" height="96" loading="lazy"></template>
            <template x-if="!line.image_url"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
        </span>
    </template>
    <div class="cart-info">
        <template x-if="line.url"><a class="cart-name" :href="line.url" x-text="line.name"></a></template>
        <template x-if="!line.url"><p class="cart-name" x-text="line.name"></p></template>
        <template x-if="line.can_change_variation">
            <button type="button" class="cart-var" :data-fk="'var-' + line.id" aria-haspopup="dialog" @click="openVariations(line, $el)" :class="{ 'is-busy': opening === line.id }" :aria-busy="opening === line.id ? 'true' : null">
                <span class="sr">Variation: </span><span x-text="line.variant_label || 'Variation'"></span><svg class="i" aria-hidden="true"><use href="#i-down"/></svg>
            </button>
        </template>
        <template x-if="!line.can_change_variation && line.variant_label">
            <p class="cart-variant" x-text="line.variant_label"></p>
        </template>
        <p class="cart-unit"><span x-text="money(line.price)"></span> each</p>
        <p class="cart-flag" x-show="line.note" x-text="line.note"></p>
    </div>
    <template x-if="line.state === 'ok' || line.state === 'short'">
        <div class="qty qty-sm">
            <button type="button" :data-fk="'minus-' + line.id" @click="step(line, -1)" :disabled="line.quantity <= 1" :aria-label="'Decrease quantity of ' + line.name"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
            <input type="number" min="1" :max="line.max !== null ? Math.max(line.max, line.quantity) : null" inputmode="numeric" :value="line.quantity" :data-fk="'qty-' + line.id" @change="setQty(line, $event.target.value)" :aria-label="'Quantity of ' + line.name">
            <button type="button" :data-fk="'plus-' + line.id" @click="step(line, 1)" :disabled="plusDisabled(line)" :aria-label="'Increase quantity of ' + line.name"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
        </div>
    </template>
    <template x-if="line.state === 'ok' || line.state === 'short'">
        <p class="cart-total" x-text="money(line.line_total)"></p>
    </template>
    <template x-if="line.state !== 'ok' && line.state !== 'short'">
        <span class="cart-qty-none" aria-hidden="true"></span>
    </template>
    <template x-if="line.state !== 'ok' && line.state !== 'short'">
        <span class="cart-qty-none" aria-hidden="true"></span>
    </template>
    <button class="cart-remove" type="button" :data-fk="'remove-' + line.id" @click="remove(line)" :class="{ 'is-busy': isRemoving(line) }" :aria-busy="isRemoving(line) ? 'true' : null" :aria-label="'Remove ' + line.name"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
</li>
