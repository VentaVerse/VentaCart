{{-- One row of the combinations table, drawn for each entry of variations on the Variations tab.
     Its values go as variants[i][value_keys][], the type and value positions that name the
     combination, and a stored row's id as variants[i][id]. The price modifier is signed; the row's price is the product's price with it
     applied, shown beside it and posted as variants[i][price]. Cost and additional cost are the
     row's own, blank or 0 for no cost. A row the server refused carries
     its message under the SKU. One root element, as an Alpine loop needs. --}}
<tr :class="rowErrors[vIndex] && 'is-invalid'">
    <td class="pin pin-1">
        <input type="hidden" :name="'variants[' + vIndex + '][image]'" :value="variation.image">
        <span class="vphoto-wrap">
            <button type="button" class="vphoto" :class="variation.image && 'vphoto--img'" aria-haspopup="dialog"
                @click="pickFor(variation, $event)" :aria-label="(variation.image ? 'Change' : 'Pick') + ' the photo for ' + variation.label">
                <template x-if="variation.image"><img :src="thumbUrl(variation.image, {{ \App\Support\Images\ImageSizes::box('admin_thumb')['width'] }}, {{ \App\Support\Images\ImageSizes::box('admin_thumb')['height'] }})" alt=""></template>
                <x-ui.icon name="image" />
            </button>
            <button type="button" class="vphoto__clear" :hidden="!variation.image" @click="variation.image = ''; touch()"
                :aria-label="'Remove the photo for ' + variation.label"><x-ui.icon name="x" /></button>
        </span>
    </td>
    <td class="pin pin-2">
        <span class="vname" x-text="variation.label"></span>
        {{-- The stored Variation this row was drawn from; a new row posts none. --}}
        <input type="hidden" :name="'variants[' + vIndex + '][id]'" :value="variation.id || ''" :disabled="!variation.id">
        <template x-for="(key, kIndex) in variation.value_keys" :key="kIndex">
            <input type="hidden" :name="'variants[' + vIndex + '][value_keys][' + kIndex + ']'" :value="key">
        </template>
    </td>
    <td>
        <input class="input input--row mono w-sku" type="text" x-model="variation.sku" :name="'variants[' + vIndex + '][sku]'"
            :aria-label="variation.label + ' SKU'" :aria-describedby="rowErrors[vIndex] ? 'f-variation-' + vIndex + '-error' : null"
            :aria-invalid="isSkuDuplicate(variation.sku, vIndex) || rowErrors[vIndex] ? 'true' : null">
        <p class="field__error vrow-error" x-show="rowErrors[vIndex]" x-cloak :id="'f-variation-' + vIndex + '-error'">
            <x-ui.icon name="alert" /><span x-text="rowErrors[vIndex]"></span>
        </p>
    </td>
    <td>
        <span class="pmod">
            <select class="select select--row pmod__sign" x-model="variation.modifier_sign" :name="'variants[' + vIndex + '][modifier_sign]'"
                :aria-label="variation.label + ' price modifier sign'">
                <option value="+">+</option>
                <option value="-">-</option>
            </select>
            <input class="input input--row mono num w-mod" type="number" step="0.01" min="0" x-model="variation.modifier_amount"
                :name="'variants[' + vIndex + '][modifier_amount]'" :aria-label="variation.label + ' price modifier'">
            <span class="pmod__total mono" x-text="'= ' + variationTotalPrice(variation).toFixed(2)"></span>
            {{-- The absolute price, which the integrations read. --}}
            <input type="hidden" :name="'variants[' + vIndex + '][price]'" :value="variationTotalPrice(variation).toFixed(2)">
        </span>
    </td>
    <td class="num">
        <input class="input input--row mono num w-mod" type="text" inputmode="decimal" placeholder="no cost" x-model="variation.cost_amount"
            :name="'variants[' + vIndex + '][cost_amount]'" :aria-label="variation.label + ' cost'">
    </td>
    <td class="num">
        <input class="input input--row mono num w-mod" type="text" inputmode="decimal" placeholder="no cost" x-model="variation.cost_additional"
            :name="'variants[' + vIndex + '][cost_additional]'" :aria-label="variation.label + ' additional cost'">
    </td>
    <td class="num">
        <input class="input input--row mono num w-qty" type="number" min="0" x-model.number="variation.quantity"
            :name="'variants[' + vIndex + '][quantity]'" :aria-label="variation.label + ' stock'">
    </td>
    <td class="num">
        <input class="input input--row mono num w-qty" type="number" step="0.001" min="0" x-model="variation.weight"
            :name="'variants[' + vIndex + '][weight]'" :aria-label="variation.label + ' weight'">
    </td>
    <td class="center">
        <label class="switch">
            {{-- An unchecked box posts nothing and the save reads presence, so the 0 always rides along. --}}
            <input type="hidden" :name="'variants[' + vIndex + '][is_active]'" value="0">
            <input type="checkbox" role="switch" x-model="variation.is_active" :name="'variants[' + vIndex + '][is_active]'" value="1"
                :aria-label="variation.label + ' for sale'">
            <span class="switch__track" aria-hidden="true"></span>
        </label>
    </td>
    <td class="col-menu">
        <x-ui.button variant="ghost" size="row" icon="x" class="rm" x-bind:aria-label="'Remove ' + variation.label" x-on:click="dropCombination(vIndex)" />
    </td>
</tr>
