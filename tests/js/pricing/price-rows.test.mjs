import { test } from 'node:test';
import assert from 'node:assert/strict';
import { freeKey, rowMarkup, unitFor, readUnits, PENDING } from '../../../resources/js/admin/price-rows.js';

test('a template row takes its key everywhere', () => {
    const html = '<tr data-price-row><td><input name="specials[__i__][value]" id="f-specials-__i__-value"></td></tr>';
    assert.equal(rowMarkup(html, 7), '<tr data-price-row><td><input name="specials[7][value]" id="f-specials-7-value"></td></tr>');
});

test('a new key skips every key a row already has', () => {
    assert.equal(freeKey(3, ['0', '1', '2']), 3);
    assert.equal(freeKey(1, ['0', '1', '2', 4]), 3);
    assert.equal(freeKey(-2, []), 0);
    assert.equal(freeKey(Number.NaN, ['0']), 1);
});

test('the unit follows the price type', () => {
    const units = readUnits('{"fixed":"₱","percent":"%"}');
    assert.equal(unitFor('fixed', units), '₱');
    assert.equal(unitFor('percent', units), '%');
    assert.equal(unitFor('amount', units), null);
    assert.deepEqual(readUnits('not json'), {});
    assert.deepEqual(readUnits(''), {});
});

test('a pending row names a form no element has', () => {
    assert.equal(PENDING, 'price-row-pending');
});
