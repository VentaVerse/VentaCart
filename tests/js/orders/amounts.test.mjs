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

// The server: shipping is 50 a unit, SAVE10 takes a tenth off, and five or more of a product cost
// 900 each instead of 1000. Group 3 pays 200 less. Product 404 has left the catalog.
let sent = [];
let refusal = null;
let hold = null;
let pricesFail = false;

beforeEach(() => {
    sent = [];
    refusal = null;
    hold = null;
    pricesFail = false;
    globalThis.fetch = async (url, options = {}) => {
        const body = options.body ? JSON.parse(options.body) : null;
        sent.push({ url, body });
        if (hold) await hold(url, body);
        if (url === '/shipping') {
            const units = body.items.reduce((n, item) => n + item.quantity, 0);
            return { ok: true, json: async () => ({ methods: [{ key: 'flat', name: 'Flat', cost: units * 50 }] }) };
        }
        if (url === '/prices') {
            if (pricesFail) return { ok: false, json: async () => ({ message: 'Server Error' }) };
            return { ok: true, json: async () => ({ prices: body.items.map((item) => {
                if (item.product_id === 404) return null;
                const price = (item.quantity >= 5 ? 900 : 1000) - (body.customer_group_id === 3 ? 200 : 0);
                return { price, base_price: 1000, group_price: price, group_price_mode: price < 1000 ? 'sale' : 'regular' };
            }) }) };
        }
        if (url === '/coupon') {
            return { ok: true, json: async () => (refusal
                ? { success: false, message: refusal }
                : { success: true, coupon_code: 'SAVE10', discount: body.subtotal / 10 }) };
        }
        return { ok: true, json: async () => ({ methods: url === '/payments' ? [{ key: 'cod', name: 'Cash on delivery' }] : [] }) };
    };
});

const settled = () => new Promise((done) => setTimeout(done, 10));
const pricings = () => sent.filter((request) => request.url === '/prices');
const checks = () => sent.filter((request) => request.url === '/coupon');

async function open(extra = {}) {
    pageData = {
        orderId: 7,
        items: [{ product_id: 3, product_variant_id: null, price: '1000.00', quantity: 1, group_price: 1000, base_price: 1000, group_price_mode: 'regular' }],
        customer: { id: '5', groupId: 2 },
        shipping: { country_id: '9' },
        shippingCost: 50,
        initialShippingMethod: 'Flat',
        coupon: { code: 'SAVE10', discount: 100 },
        urls: { prices: '/prices', shipping: '/shipping', payments: '/payments', zones: '/zones', coupon: '/coupon' },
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
    await change(form, (f) => { f.items[0].quantity = 2; });
    await change(form, (f) => { f.items[0].quantity = 5; });
    waiting[1]();
    await settled();
    waiting[0]();
    await settled();

    assert.equal(form.couponDiscount, 450);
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

test('the price follows the quantity, and the discount and shipping follow the price', async () => {
    const form = await open();
    await change(form, (f) => { f.items[0].quantity = 5; });

    assert.deepEqual(pricings()[0].body, { customer_group_id: 2, items: [{ product_id: 3, product_variant_id: null, quantity: 5 }] });
    assert.equal(form.items[0].price, 900);
    assert.equal(form.items[0].group_price_mode, 'sale');
    assert.equal(form.couponDiscount, 450);
    assert.equal(checks().length, 1, 'The coupon is checked once, on the new price.');
    assert.equal(sent.filter((request) => request.url === '/shipping').at(-1).body.items[0].price, 900);

    await change(form, (f) => { f.items[0].quantity = 4; });
    assert.equal(form.items[0].price, 1000);
});

test('a price that was typed stays, and its current price still follows', async () => {
    const form = await open();
    await change(form, (f) => { f.items[0].price = '950'; });
    await change(form, (f) => { f.items[0].quantity = 5; });

    assert.equal(form.items[0].price, '950');
    assert.equal(form.items[0].group_price, 900);
});

test('opening a saved order asks for no price, and an older price stays when the quantity changes', async () => {
    const form = await open({ items: [{ product_id: 3, product_variant_id: null, price: '820.00', quantity: 1, group_price: 1000, base_price: 1000 }] });
    assert.equal(pricings().length, 0);

    await change(form, (f) => { f.items[0].quantity = 5; });
    assert.equal(form.items[0].price, '820.00');
});

test('a product just added is already priced, and then follows its quantity', async () => {
    const form = await open({ items: [] });
    form.addProduct({ product_id: 3, product_variant_id: 8, name: 'Demo Widget', price: 1000, base_price: 1000, group_price: 1000, group_price_mode: 'regular', stock: 9 });
    await settled();
    assert.equal(pricings().length, 0);

    await change(form, (f) => { f.items[0].quantity = 6; });
    assert.equal(form.items[0].price, 900);
});

test('custom lines, products gone from the catalog and empty quantities keep their price', async () => {
    const form = await open({ items: [
        { product_id: '', name: 'Engraving', is_custom: true, price: 40, quantity: 1 },
        { product_id: 404, price: '70.00', quantity: 1, group_price: 70, base_price: 70 },
    ] });
    await change(form, (f) => { f.items[0].quantity = 5; f.items[1].quantity = 5; });
    assert.equal(form.items[0].price, 40);
    assert.equal(form.items[1].price, '70.00');

    const asked = pricings().length;
    await change(form, (f) => { f.items[1].quantity = ''; });
    assert.equal(pricings().length, asked);
});

test('lines back from a refused save learn their current price and keep their own', async () => {
    const form = await open({ items: [{ product_id: 3, product_variant_id: null, price: '820.00', quantity: 5, group_price: null }] });
    assert.equal(form.items[0].group_price, 900);
    assert.equal(form.items[0].price, '820.00');
});

test('of two prices under way the latest quantity wins', async () => {
    const form = await open();
    const waiting = [];
    hold = (url) => (url === '/prices' ? new Promise((done) => waiting.push(done)) : null);
    form.items[0].quantity = 5;
    form.refreshMethods();
    form.items[0].quantity = 2;
    form.refreshMethods();
    await settled();
    waiting[1]();
    await settled();
    waiting[0]();
    await settled();

    assert.equal(form.items[0].price, 1000);
});

test('a save right after a quantity change waits for the price and what follows from it', async () => {
    const form = await open();
    form.items[0].quantity = 5;
    const event = await save(form);

    assert.ok(event.stopped && event.again);
    assert.equal(form.items[0].price, 900);
    assert.equal(form.couponDiscount, 450);
    assert.equal(form.shippingCost, 250);
    assert.equal((await save(form)).stopped, false);
});

test('a save stops once when the prices could not be read', async () => {
    const form = await open();
    pricesFail = true;
    form.items[0].quantity = 5;

    const first = await save(form);
    assert.ok(first.stopped && !first.again);
    assert.match(form.lookupMessage, /price/);
    assert.equal(form.items[0].price, '1000.00');
    assert.equal((await save(form)).stopped, false);
});

const reseller = { id: 6, name: 'Maria Santos', first_name: 'Maria', last_name: 'Santos', email: 'maria@example.com', customer_group_id: 3, customer_group_name: 'Resellers', addresses: [] };

test('changing the customer empties both addresses and keeps the products', async () => {
    const form = await open({ shipping: { country_id: '9', city: 'Makati' }, billing: { first_name: 'Juan', city: 'Makati' }, differentBilling: true });
    form.clearCustomer();

    assert.equal(form.items.length, 1);
    assert.equal(form.shipping.city, '');
    assert.equal(form.billing.city, '');
    assert.equal(form.billing.first_name, '');
    assert.equal(form.differentBilling, false);
    assert.equal(form.shippingMethod, '');
    assert.equal(form.shippingCost, 0, 'The quote was for the address that went.');
});

test('the products take the new customer\'s prices, and a typed price stays', async () => {
    const line = { product_variant_id: null, quantity: 1, group_price: 1000, base_price: 1000 };
    const form = await open({ items: [{ ...line, product_id: 3, price: '1000.00' }, { ...line, product_id: 4, price: '950' }] });
    form.clearCustomer();
    form.selectCustomer(reseller);
    await settled();

    assert.equal(form.items[0].price, 800);
    assert.equal(form.items[1].price, '950');
    assert.equal(form.couponDiscount, 175);
});

test('a typed shipping cost outlives a change of customer', async () => {
    const form = await open();
    form.shippingCost = 99;
    form.clearCustomer();
    assert.equal(form.shippingCost, 99);
});

test('a quote for the address that went is dropped when it answers late', async () => {
    const form = await open();
    let answer;
    hold = (url) => (url === '/shipping' ? new Promise((done) => { answer = done; }) : null);
    form.refreshMethods();
    await settled();
    form.clearCustomer();
    answer();
    await settled();
    assert.deepEqual(form.availableShippingMethods, []);
    assert.equal(form.loadingShipping, false);
});

test('a new customer is priced as the default group', async () => {
    const form = await open({ customer: { id: '6', groupId: 3 }, items: [{ product_id: 3, product_variant_id: null, price: 800, quantity: 1, group_price: 800, base_price: 1000 }] });
    form.clearCustomer();
    form.startNewCustomer();
    await settled();
    assert.equal(form.items[0].price, 1000);
});

test('an order with no customer shows its buyer and takes products; a new order waits for one', async () => {
    const none = { id: '', firstName: 'Juan' };
    assert.equal((await open({ customer: none, noCustomer: true })).hasBuyer, true);
    const fresh = await open({ customer: none, noCustomer: false });
    assert.equal(fresh.hasBuyer, false);
    fresh.startNewCustomer();
    assert.equal(fresh.hasBuyer, true);
});

test('linking an order that had no customer keeps the address it has', async () => {
    const form = await open({ customer: { id: '' }, noCustomer: true, shipping: { country_id: '9', city: 'Makati' } });
    form.selectCustomer(reseller);
    await settled();
    assert.equal(form.shipping.city, 'Makati');
    assert.equal(form.customerFirstName, 'Maria');
});

test('saved methods that are no longer offered are listed by name and stay chosen', async () => {
    const form = await open({ initialShippingMethod: 'Old Courier', initialPaymentMethod: 'old_gateway', paymentTitle: 'Old Gateway' });

    assert.equal(form.shippingMethod, 'Old Courier');
    assert.equal(form.keptShipping, 'Old Courier');
    assert.equal(form.paymentMethod, 'old_gateway');
    assert.deepEqual(form.keptPayment, { key: 'old_gateway', name: 'Old Gateway' });

    await change(form, (f) => { f.items[0].quantity = 2; });
    assert.equal(form.shippingMethod, 'Old Courier');
    assert.equal(form.paymentMethod, 'old_gateway');
});

test('a saved method that is still offered is not listed twice', async () => {
    const form = await open({ initialPaymentMethod: 'cod', paymentTitle: 'Cash on delivery' });
    assert.equal(form.shippingMethod, 'Flat');
    assert.equal(form.keptShipping, '');
    assert.equal(form.paymentMethod, 'cod');
    assert.equal(form.keptPayment, null);
});

test('an order with no country keeps its saved methods', async () => {
    const form = await open({ shipping: { country_id: '' }, initialPaymentMethod: 'old_gateway', paymentTitle: 'Old Gateway', initialShippingMethod: 'Old Courier' });
    assert.equal(form.shippingMethod, 'Old Courier');
    assert.equal(form.paymentMethod, 'old_gateway');
});
