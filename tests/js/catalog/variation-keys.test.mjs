import { test } from 'node:test';
import assert from 'node:assert/strict';
import { dropValue } from '../../../resources/js/admin/variation-keys.js';

const rows = () => [
    { id: 11, sku: 'DEMO-001-S-RED', value_keys: ['0_0', '1_0'] },
    { id: 12, sku: 'DEMO-001-S-BLUE', value_keys: ['0_0', '1_1'] },
    { id: 13, sku: 'DEMO-001-S-GREEN', value_keys: ['0_0', '1_2'] },
    { id: 14, sku: 'DEMO-001-M-GREEN', value_keys: ['0_1', '1_2'] },
];

test('the rows using a removed value go, and later values of its type move up one place', () => {
    const left = dropValue(rows(), 1, 1);

    assert.deepEqual(left.map((row) => row.id), [11, 13, 14]);
    assert.deepEqual(left.map((row) => row.value_keys), [['0_0', '1_0'], ['0_0', '1_1'], ['0_1', '1_1']]);
});

test('positions of the other type stay where they were', () => {
    const left = dropValue(rows(), 0, 0);

    assert.deepEqual(left.map((row) => row.id), [14]);
    assert.deepEqual(left[0].value_keys, ['0_0', '1_2']);
});

test('the rows given are not changed', () => {
    const given = rows();
    dropValue(given, 1, 0);

    assert.deepEqual(given[1].value_keys, ['0_0', '1_1']);
});
