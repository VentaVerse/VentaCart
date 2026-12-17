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

// The server: shipping is 50 a unit, and SAVE10 takes a tenth off.
let sent = [];
let refusal = null;
let hold = null;

beforeEach(() => {
    sent = [];
    refusal = null;
    hold = null;
    globalThis.fetch = async (url, options = {}) => {
        const body = options.body ? JSON.parse(options.body) : null;
        sent.push({ url, body });
        if (hold) await hold(url, body);
        if (url === '/shipping') {
            const units = body.items.reduce((n, item) => n + item.quantity, 0);
            return { ok: true, json: async () => ({ methods: [{ key: 'flat', name: 'Flat', cost: units * 50 }] }) };
        }
        if (url === '/coupon') {
            return { ok: true, json: async () => (refusal
                ? { success: false, message: refusal }
                : { success: true, coupon_code: 'SAVE10', discount: body.subtotal / 10 }) };
        }
        return { ok: true, json: async () => ({ methods: [] }) };
    };
});

const settled = () => new Promise((done) => setTimeout(done, 10));
const checks = () => sent.filter((request) => request.url === '/coupon');

async function open(extra = {}) {
    pageData = {
        orderId: 7,
        items: [{ product_id: 3, product_variant_id: null, price: '1000.00', quantity: 1 }],
        customer: { id: '5', groupId: 2 },
        shipping: { country_id: '9' },
        shippingCost: 50,
        initialShippingMethod: 'Flat',
        coupon: { code: 'SAVE10', discount: 100 },
        urls: { shipping: '/shipping', payments: '/payments', zones: '/zones', coupon: '/coupon' },
        ...extra,
    };
    const form = globalThis.orderForm();
    form.$nextTick = async (then) => { if (then) then(); };
    await form.init();
    await settled();
    return form;
}

async function change(form, edit) {
    edit(form);
    form.refreshMethods();
    await settled();
}

test('opening a saved order checks no coupon and changes no amount', async () => {
    const form = await open({ shippingCost: 80, coupon: { code: 'SAVE10', discount: 77 } });

    assert.equal(form.couponDiscount, 77);
    assert.equal(form.shippingCost, 80);
    assert.equal(checks().length, 0);
});

test('the discount follows the lines, and the check is told what the order holds', async () => {
    const form = await open();
    await change(form, (f) => { f.items[0].quantity = 2; });

    assert.equal(form.couponDiscount, 200);
    assert.deepEqual(checks()[0].body, {
        code: 'SAVE10', subtotal: 2000, customer_id: '5', order_id: 7,
        items: [{ product_id: 3, price: 1000, quantity: 2 }],
    });
});

test('the discount follows the customer, and an address change leaves it alone', async () => {
    const form = await open({ coupon: { code: 'SAVE10', discount: 77 } });
    await change(form, (f) => { f.shipping.city = 'Another City'; });
    assert.equal(form.couponDiscount, 77);

    await change(form, (f) => { f.customerId = '6'; });
    assert.equal(form.couponDiscount, 100);
});

test('a coupon that no longer applies says so and keeps its discount', async () => {
    const form = await open();
    refusal = 'This coupon has expired.';
    await change(form, (f) => { f.items[0].quantity = 2; });

    assert.equal(form.couponCode, 'SAVE10');
    assert.equal(form.couponDiscount, 100);
    assert.equal(form.couponError, 'This coupon has expired. The discount was not updated.');

    refusal = null;
    await change(form, (f) => { f.items[0].quantity = 3; });
    assert.equal(form.couponDiscount, 300);
    assert.equal(form.couponError, '');
});

test('a removed coupon stays removed, even when its check answers late', async () => {
    const form = await open();
    let answer;
    hold = (url) => (url === '/coupon' ? new Promise((done) => { answer = done; }) : null);
    form.items[0].quantity = 2;
    form.refreshMethods();
    await settled();
    form.removeCoupon();
    answer();
    await settled();

    assert.equal(form.couponCode, '');
    assert.equal(form.couponDiscount, 0);
});

test('of two checks under way the latest lines win', async () => {
    const form = await open();
    const waiting = [];
    hold = (url) => (url === '/coupon' ? new Promise((done) => waiting.push(done)) : null);
    form.items[0].quantity = 2;
    form.refreshMethods();
    form.items[0].quantity = 5;
    form.refreshMethods();
    await settled();
    waiting[1]();
    await settled();
    waiting[0]();
    await settled();

    assert.equal(form.couponDiscount, 500);
});

test('the shipping cost follows the quote it came from', async () => {
    const form = await open();
    await change(form, (f) => { f.items[0].quantity = 3; });
    assert.equal(form.shippingCost, 150);
});

test('a shipping cost that was typed is never replaced', async () => {
    const form = await open();
    form.shippingCost = 99;
    await change(form, (f) => { f.items[0].quantity = 3; });
    assert.equal(form.shippingCost, 99);

    // Picking the method again takes its quote, as before.
    form.onShippingMethodChange();
    assert.equal(form.shippingCost, 150);
});

test('a method typed by hand keeps its cost', async () => {
    const form = await open();
    form.shippingMethod = 'custom';
    form.onShippingMethodChange();
    form.shippingCost = 50;
    await change(form, (f) => { f.items[0].quantity = 3; });
    assert.equal(form.shippingCost, 50);
});

function save(form) {
    const event = {
        target: { id: 'order-form', requestSubmit() { event.again = true; } },
        submitter: null, stopped: false, again: false,
        preventDefault() { this.stopped = true; },
        stopImmediatePropagation() {},
    };
    return form.holdSave(event).then(() => event);
}

test('a save right after a change waits for the new amounts', async () => {
    const form = await open();
    form.items[0].quantity = 2;
    const event = await save(form);

    assert.ok(event.stopped && event.again);
    assert.equal(form.couponDiscount, 200);
    assert.equal(form.shippingCost, 100);

    const next = await save(form);
    assert.equal(next.stopped, false, 'With nothing to wait for, the save goes through.');
});

test('a save stops once when its coupon is refused, so the message is seen', async () => {
    const form = await open();
    refusal = 'This coupon has expired.';
    form.items[0].quantity = 2;

    const first = await save(form);
    assert.ok(first.stopped && !first.again);
    assert.match(form.couponError, /expired/);

    const second = await save(form);
    assert.equal(second.stopped, false);
});
