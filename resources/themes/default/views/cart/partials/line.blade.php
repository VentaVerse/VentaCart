{{-- One line of the cart, inside an x-for that names it `item`. --}}
<li class="cart-line" x-show="!item._removed">
    <a class="cart-thumb" :href="item.product ? '/product/' + item.product.slug : '#'" tabindex="-1" aria-hidden="true">
        <template x-if="item.thumb"><img :src="item.thumb" alt="" loading="lazy"></template>
        <template x-if="!item.thumb"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
    </a>
    <div class="cart-info">
        <a class="cart-name" :href="item.product ? '/product/' + item.product.slug : '#'" x-text="item.name"></a>
        <p class="cart-variant" x-show="item.variant_label" x-text="item.variant_label"></p>
        <p class="cart-unit"><span x-text="money(parseFloat(item.price))"></span> each</p>
        <p class="cart-flag" x-show="outOfStockIds.includes(item.id)">Sold out or not enough left</p>
        <p class="cart-flag" x-show="unavailableIds.includes(item.id)">No longer available</p>
    </div>
    <div class="qty qty-sm">
        <button type="button" @click="decrement(item)" aria-label="Decrease quantity"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
        <input type="number" min="1" inputmode="numeric" :value="item.quantity" @change="setQty(item, $event.target.value)" :aria-label="'Quantity of ' + item.name">
        <button type="button" @click="increment(item)" aria-label="Increase quantity"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
    </div>
    <p class="cart-total" x-text="money(item.price * item.quantity)"></p>
    <button class="cart-remove" type="button" @click="removeItem(item)" :aria-label="'Remove ' + item.name"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
</li>
