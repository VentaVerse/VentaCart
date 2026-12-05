// A Variation row names its combination by type and value positions: "1_2" is the third value
// of the second type. Removing a value moves every later value of that type up one place, so
// the rows' names move with it. Without this, the rows after the removed value would be read
// as the wrong combination and take another row's SKU, stock and stored Variation id.

/**
 * The rows left after value valueIndex of type typeIndex is removed: rows using that value
 * are dropped, and later positions of the same type are moved up one. Returns new row objects.
 */
export function dropValue(variations, typeIndex, valueIndex) {
    const removed = typeIndex + '_' + valueIndex;

    return variations
        .filter((row) => !(row.value_keys || []).includes(removed))
        .map((row) => ({
            ...row,
            value_keys: (row.value_keys || []).map((key) => {
                const [type, position] = String(key).split('_').map(Number);
                return type === typeIndex && position > valueIndex ? type + '_' + (position - 1) : key;
            }),
        }));
}
