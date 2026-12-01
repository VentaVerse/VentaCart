{{-- One Variation type, drawn for each entry of variationTypes on the Variations tab: its name,
     its values as chips, Add value and Remove. One root element, as an Alpine loop needs. --}}
<div class="vtype">
    <div class="field vtype__name">
        <span class="label"><label :for="'f-vtype-' + typeIndex">Variation type</label></span>
        <input class="input" :id="'f-vtype-' + typeIndex" type="text" x-model="type.name" :name="'variant_types[' + typeIndex + '][name]'"
            placeholder="Such as Size" @input="generateCombinations()">
    </div>
    <div class="field vtype__body">
        <span class="label">Values</span>
        <div class="vtype__vals">
            <template x-for="(value, valueIndex) in type.values" :key="valueIndex">
                <span class="vchip">
                    <input class="input vchip__in" type="text" x-model="type.values[valueIndex]" :name="'variant_types[' + typeIndex + '][values][' + valueIndex + ']'"
                        placeholder="Value" :aria-label="value === '' ? 'Value' : value + ' value'" @input="generateCombinations()">
                    <button type="button" class="vchip__x" :aria-label="value === '' ? 'Remove this value' : 'Remove ' + value"
                        @click="type.values.splice(valueIndex, 1); generateCombinations(); touch()"><x-ui.icon name="x" /></button>
                </span>
            </template>
            <x-ui.button variant="ghost" size="row" icon="plus" x-on:click="type.values.push(''); touch()">Add value</x-ui.button>
        </div>
    </div>
    <div class="vtype__menu">
        <x-ui.button variant="ghost" size="row" icon="trash" class="rm" x-bind:aria-label="type.name === '' ? 'Remove this Variation type' : 'Remove ' + type.name"
            x-on:click="removeVariationType(typeIndex); touch()" />
    </div>
</div>
