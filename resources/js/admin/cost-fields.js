// The product cost fields (resources/views/admin/costs/fields.blade.php). A product with
// Variations holds no cost of its own: each Variation carries its cost. The boxes are hidden and
// disabled, so a disabled box is never posted.
//
// showOwnCost(root, varied) hides or shows the boxes inside root; call it whenever the product gains its
// first Variation or loses its last one.

export function showOwnCost(root, varied) {
    if (!root || typeof root.querySelector !== 'function') return;

    const own = root.querySelector('[data-own-cost]');
    const on = Boolean(varied);

    if (own) {
        own.hidden = on;
        own.querySelectorAll('input[name], select[name]').forEach((input) => { input.disabled = on; });
    }
}

// What the product's own boxes hold now, for rows made when the first Variations are added:
// they start from the product's cost. Blank when a box is missing or empty.
export function ownCost(root, field) {
    if (!root || typeof root.querySelector !== 'function') return '';
    const box = root.querySelector('[data-own-cost] [name="' + field + '"]');
    return box && typeof box.value === 'string' ? box.value.trim() : '';
}
