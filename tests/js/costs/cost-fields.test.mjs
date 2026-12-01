import { test } from 'node:test';
import assert from 'node:assert/strict';
import { showOwnCost, ownCost } from '../../../resources/js/admin/cost-fields.js';

// A stand-in for the few DOM calls the module makes.
function page(values = {}) {
    const inputs = Object.entries(values).map(([name, value]) => ({ name, value, disabled: false }));
    const own = {
        hidden: false,
        querySelectorAll: (selector) => (selector === 'input[name], select[name]' ? inputs : []),
    };
    const note = { hidden: true };
    return {
        own,
        note,
        inputs,
        querySelector(selector) {
            if (selector === '[data-own-cost]') return own;
            if (selector === '[data-variation-cost-note]') return note;
            const match = /^\[data-own-cost\] \[name="(.+)"\]$/.exec(selector);
            return match ? inputs.find((input) => input.name === match[1]) || null : null;
        },
    };
}

test('with Variations the own boxes hide and stop posting, and the note shows', () => {
    const root = page({ cost_amount: '600', cost_percentage: '', cost_additional: '20' });

    showOwnCost(root, true);

    assert.equal(root.own.hidden, true);
    assert.equal(root.note.hidden, false);
    assert.deepEqual(root.inputs.map((input) => input.disabled), [true, true, true]);
});

test('losing the last Variation brings the own boxes back', () => {
    const root = page({ cost_amount: '600' });
    showOwnCost(root, true);

    showOwnCost(root, false);

    assert.equal(root.own.hidden, false);
    assert.equal(root.note.hidden, true);
    assert.equal(root.inputs[0].disabled, false);
});

test('a missing root or part is left alone', () => {
    assert.doesNotThrow(() => showOwnCost(null, true));
    assert.doesNotThrow(() => showOwnCost({ querySelector: () => null }, true));
});

test('a new row reads the product cost as its boxes hold it', () => {
    const root = page({ cost_amount: ' 600.50 ', cost_additional: '' });

    assert.equal(ownCost(root, 'cost_amount'), '600.50');
    assert.equal(ownCost(root, 'cost_additional'), '');
    assert.equal(ownCost(root, 'cost_percentage'), '');
    assert.equal(ownCost(null, 'cost_amount'), '');
});
