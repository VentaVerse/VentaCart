import { test, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

// The order form defines itself on the page; a bare page is enough to load it.
let pageData = {};
globalThis.window = globalThis;
globalThis.document = {
    getElementById: (id) => (id === 'order-form-data' ? { textContent: JSON.stringify(pageData) } : null),
    querySelector: () => null,
};

await import('../../../resources/js/pages/order-form.js');
const { customerAddress } = await import('../../../resources/js/admin/customer-address.js');

const PROVIDER = {
    fields: [
        { key: 'state', endpoint: '/state' },
        { key: 'city', endpoint: '/city', paramName: 'parent', paramFrom: 'state' },
        { key: 'district', endpoint: '/district', paramName: 'parent', paramFrom: 'city' },
        { key: 'barangay', endpoint: '/barangay', paramName: 'parent', paramFrom: 'district|city' },
    ],
};
const PLACES = {
    '/state': [{ id: 1, name: 'Sample Province' }],
    '/city?parent=1': [{ id: 11, name: 'Listed City' }, { id: 12, name: 'District City' }],
    '/district?parent=12': [{ id: 121, name: 'North District' }],
    '/barangay?parent=11': [{ id: 111, name: 'San Juan' }],
    '/barangay?parent=121': [{ id: 1211, name: 'Santa Cruz' }],
    '/zones?country_id=5': [{ id: 51, name: 'Listed State' }],
};
let asked = [];
let down = false;

beforeEach(() => {
    asked = [];
    down = false;
    globalThis.fetch = async (url) => {
        asked.push(url);
        if (down) throw new Error('offline');
        return { ok: true, json: async () => structuredClone(PLACES[url] || []) };
    };
});

const names = (list) => list.map((place) => place.name);

async function order(shipping) {
    pageData = { shipping, providers: { 1: PROVIDER }, urls: { zones: '/zones' } };
    const form = globalThis.orderForm();
    form.$nextTick = async (then) => { if (then) then(); };
    await form.init();
    return { address: form.shipping, lists: form.shippingDropdowns, form };
}

async function customer(start) {
    const page = customerAddress({ start, providers: { 1: PROVIDER }, zonesUrl: '/zones' });
    page.$nextTick = async () => {};
    page.$root = { closest: () => null };
    await page.init();
    return { address: page.address, lists: page.lists };
}

for (const [screen, open] of [['order form', order], ['customer address', customer]]) {
    test(`${screen}: a saved city the list does not have keeps its barangay`, async () => {
        const { address, lists } = await open({ country_id: '1', state: 'Sample Province', city: 'Old City Name', barangay: 'Poblacion' });

        assert.equal(address.city, 'Old City Name');
        assert.equal(address.barangay, 'Poblacion');
        assert.deepEqual(names(lists.cities), ['Listed City', 'District City', 'Old City Name']);
        assert.deepEqual(names(lists.barangays), ['Poblacion']);
        assert.ok(!asked.some((url) => url.startsWith('/barangay')), 'A city without an id has no lists to ask for.');
    });

    test(`${screen}: a saved province the list does not have keeps the whole place`, async () => {
        const { address, lists } = await open({ country_id: '1', state: 'Old Province', city: 'Old City Name', district: 'Old District', barangay: 'Poblacion' });

        assert.deepEqual([address.state, address.city, address.district, address.barangay], ['Old Province', 'Old City Name', 'Old District', 'Poblacion']);
        assert.deepEqual(names(lists.provinces), ['Sample Province', 'Old Province']);
        assert.deepEqual(names(lists.cities), ['Old City Name']);
        assert.deepEqual(names(lists.districts), ['Old District']);
        assert.deepEqual(names(lists.barangays), ['Poblacion']);
    });

    test(`${screen}: an address saved without its province or district keeps the rest`, async () => {
        const noProvince = await open({ country_id: '1', city: 'Listed City', barangay: 'San Juan' });
        assert.deepEqual(names(noProvince.lists.barangays), ['San Juan']);

        const noDistrict = await open({ country_id: '1', state: 'Sample Province', city: 'District City', barangay: 'Santa Cruz' });
        assert.equal(noDistrict.address.barangay, 'Santa Cruz');
        assert.deepEqual(names(noDistrict.lists.barangays), ['Santa Cruz']);
    });

    test(`${screen}: a place the lists have is not listed twice`, async () => {
        const { lists } = await open({ country_id: '1', state: 'Sample Province', city: 'District City', district: 'North District', barangay: 'Santa Cruz' });

        assert.deepEqual(names(lists.provinces), ['Sample Province']);
        assert.deepEqual(names(lists.cities), ['Listed City', 'District City']);
        assert.deepEqual(names(lists.districts), ['North District']);
        assert.deepEqual(names(lists.barangays), ['Santa Cruz']);
    });

    test(`${screen}: lists that cannot be loaded lose nothing`, async () => {
        down = true;
        const { address, lists } = await open({ country_id: '1', state: 'Sample Province', city: 'Listed City', barangay: 'San Juan' });

        assert.equal(address.barangay, 'San Juan');
        assert.deepEqual(names(lists.barangays), ['San Juan']);
    });

    test(`${screen}: a saved state its country does not list stays, and a country without states keeps its text box`, async () => {
        const listed = await open({ country_id: '5', state: 'Old State', city: 'Anywhere' });
        assert.deepEqual(names(listed.lists.zones), ['Listed State', 'Old State']);

        const typed = await open({ country_id: '6', state: 'Typed State', city: 'Anywhere' });
        assert.deepEqual(typed.lists.zones, []);
    });
}

test('order form: picking another city loads its own barangays and drops the old one', async () => {
    const { address, lists, form } = await order({ country_id: '1', state: 'Sample Province', city: 'Old City Name', barangay: 'Poblacion' });

    address.city = 'Listed City';
    await form._onCityChange(address, lists);

    assert.equal(address.barangay, '');
    assert.deepEqual(names(lists.barangays), ['San Juan']);
});
