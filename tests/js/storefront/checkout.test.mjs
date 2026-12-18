import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const file = new URL('../../../resources/themes/default/js/alpine/checkout.js', import.meta.url);
const skip = !existsSync(file) && 'the default theme is not here';

const later = (ms = 20) => new Promise((r) => setTimeout(r, ms));
const item = (id, extra = {}) => ({ id, name: `Demo ${id}`, variant_label: null, price: 100, quantity: 1, image: null, ...extra });

// The server keeps each line's quantity; every PATCH waits until released.
function server({ hold = false, fail = false } = {}) {
  const asked = [];
  const gates = [];
  const quantities = {};
  globalThis.window = { dispatchEvent() {}, addEventListener() {}, location: { href: '' }, scrollTo() {} };
  globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
  globalThis.document = { querySelector: () => ({ content: 'token' }) };
  globalThis.confirm = () => true;
  globalThis.fetch = async (url, init = {}) => {
    const body = init.body ? JSON.parse(init.body) : null;
    asked.push({ method: init.method || 'GET', url, body });
    if (url === '/checkout/shipping-rates') return { ok: true, json: async () => ({ methods: [{ key: 'flat_rate', cost: 0 }], message: null }) };
    if (hold) await new Promise((resolve) => gates.push(resolve));
    if (fail) return { ok: false, status: 500, json: async () => ({ success: false }) };
    const id = Number(url.split('/').pop());
    quantities[id] = body.quantity;
    const subtotal = Object.values(quantities).reduce((sum, q) => sum + q * 100, 0);
    return { ok: true, status: 200, json: async () => ({ success: true, quantity: body.quantity, price: 100, subtotal, count: 1 }) };
  };
  // Lets every held answer through, including those asked for after the first.
  const releaseAll = async () => {
    for (let round = 0; round < 10; round += 1) {
      gates.splice(0).forEach((resolve) => resolve());
      await later(5);
    }
  };
  return { asked, releaseAll };
}

async function wizard(items) {
  const { default: register } = await import(file);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  const subtotal = items.reduce((sum, i) => sum + i.price * i.quantity, 0);
  return make([{ id: 1 }], 1, items, subtotal, [{ key: 'flat_rate', cost: 0 }], [{ key: 'cod' }], []);
}

const patches = (asked) => asked.filter((r) => r.method === 'PATCH').map((r) => r.body.quantity);

test('two quick presses on + both count, and the server ends on the last quantity', { skip }, async () => {
  const { asked, releaseAll } = server({ hold: true });
  const w = await wizard([item(1)]);
  const line = w.items[0];

  const first = w.updateItemQty(line, line.quantity + 1);
  const second = w.updateItemQty(line, line.quantity + 1);
  assert.equal(line.quantity, 3, 'The second press counts from the first.');
  assert.ok(w.isItemUpdating(line));
  assert.equal(w.qtySaving, 2);

  await later();
  await releaseAll();
  await Promise.all([first, second]);

  assert.deepEqual(patches(asked), [3], 'The older wish is skipped once a newer one waits.');
  assert.equal(line.quantity, 3);
  assert.equal(w.subtotal, 300);
  assert.equal(w.qtySaving, 0);
  assert.equal(w.isItemUpdating(line), false);
});

test('a quantity that fails to save goes back to what the server has', { skip }, async () => {
  server({ fail: true });
  const w = await wizard([item(1, { quantity: 2 })]);
  const line = w.items[0];

  await w.updateItemQty(line, 5);

  assert.equal(line.quantity, 2);
  assert.notEqual(w.stockWarning, '', 'The shopper is told it did not save.');
  assert.equal(w.subtotal, 200);
});

test('a second press on Remove is ignored while the first is on its way', { skip }, async () => {
  const { asked, releaseAll } = server({ hold: true });
  const w = await wizard([item(1), item(2)]);
  const line = w.items[0];

  const removing = w.removeCheckoutItem(line);
  assert.ok(w.isRemovingItem(line));
  await w.removeCheckoutItem(line);
  await w.updateItemQty(line, 4);
  await later();
  await releaseAll();
  await removing;

  assert.deepEqual(patches(asked), [0]);
  assert.deepEqual(w.items.map((i) => i.id), [2]);
  assert.equal(w.isRemovingItem(line), false);
});

test('the order cannot be placed while a quantity is being saved', { skip }, async () => {
  const { releaseAll } = server({ hold: true });
  const w = await wizard([item(1)]);

  const saving = w.updateItemQty(w.items[0], 2);
  w.submitOrder();
  assert.equal(w.showConfirmModal, false);

  await later();
  await releaseAll();
  await saving;
  w.submitOrder();
  assert.equal(w.showConfirmModal, true);
});

test('a coupon is applied and removed once however often it is pressed', { skip }, async () => {
  const asked = [];
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  globalThis.window = { dispatchEvent() {}, addEventListener() {}, location: { href: '' } };
  globalThis.document = { querySelector: () => ({ content: 'token' }) };
  globalThis.fetch = async (url, init = {}) => {
    asked.push(url);
    if (url.startsWith('/checkout/coupon')) await gate;
    return { ok: true, json: async () => ({ success: true, coupon_code: 'DEMO', discount: '10', methods: [] }) };
  };
  const w = await wizard([item(1)]);
  w.couponInput = 'DEMO';

  const applying = w.applyCoupon();
  await w.applyCoupon();
  assert.equal(w.couponLoading, true);
  release();
  await applying;
  assert.equal(w.couponCode, 'DEMO');

  const removing = w.removeCoupon();
  assert.equal(w.couponRemoving, true);
  await w.removeCoupon();
  await removing;
  assert.equal(w.couponRemoving, false);
  assert.equal(w.couponCode, '');
  assert.deepEqual(asked.filter((u) => u.startsWith('/checkout/coupon')), ['/checkout/coupon/apply', '/checkout/coupon/remove']);
});

// The shipping-rates endpoint answers from a list of replies, in order; each may wait on a gate.
function ratesServer(replies) {
  const asked = [];
  globalThis.window = { dispatchEvent() {}, addEventListener() {}, location: { href: '' }, scrollTo() {} };
  globalThis.document = { querySelector: () => ({ content: 'token' }) };
  globalThis.fetch = async (url, init = {}) => {
    asked.push({ url, body: init.body ? JSON.parse(init.body) : null });
    const reply = replies.shift() || { ok: true, body: { methods: [], message: null } };
    if (reply.gate) await reply.gate;
    return { ok: reply.ok, status: reply.ok ? 200 : (reply.status || 500), json: async () => reply.body };
  };
  return asked;
}

async function wizardWith(methods, message = '') {
  const { default: register } = await import(file);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  return make([{ id: 1 }, { id: 2 }], 1, [item(1)], 100, methods, [{ key: 'cod' }], [], {}, message);
}

const NONE = 'No delivery option is available for this address. Check the address, or contact the store for help.';

test('with no delivery option the shopper is told and cannot go on to payment', { skip }, async () => {
  ratesServer([]);
  const w = await wizardWith([], NONE);

  assert.equal(w.selectedShipping, '', 'No made-up method key is sent.');
  assert.equal(w.noDeliveryOption, true);
  assert.equal(w.shippingMessage, NONE);
  assert.equal(w.canContinue, false);
  w.goToStep(2);
  assert.equal(w.step, 1);
  w.submitOrder();
  assert.equal(w.showConfirmModal, false);
});

test('options that disappear on the payment step send the shopper back to the address', { skip }, async () => {
  ratesServer([{ ok: true, body: { methods: [], message: NONE } }]);
  const w = await wizardWith([{ key: 'flat_rate_1', cost: 100 }]);
  w.goToStep(2);
  assert.equal(w.step, 2);

  await w.refreshShippingRates();

  assert.equal(w.step, 1);
  assert.equal(w.selectedShipping, '');
  assert.equal(w.shippingMessage, NONE);
  w.submitOrder();
  assert.equal(w.showConfirmModal, false);
});

test('choosing an address with options lets the shopper go on, keeping a choice still offered', { skip }, async () => {
  ratesServer([{ ok: true, body: { methods: [{ key: 'a', cost: 1 }, { key: 'b', cost: 2 }], message: null } }]);
  const w = await wizardWith([], NONE);
  w.selectedShipping = 'b';
  w.selectAddress(2);
  await later();

  assert.equal(w.selectedShipping, 'b');
  assert.equal(w.shippingMessage, '');
  assert.equal(w.canContinue, true);
  w.goToStep(2);
  assert.equal(w.step, 2);
});

test('a failed rates request leaves no option to choose and asks to try again', { skip }, async () => {
  ratesServer([{ ok: false, status: 429, body: { message: 'Too Many Attempts.' } }]);
  const w = await wizardWith([{ key: 'flat_rate_1', cost: 100 }]);

  await w.refreshShippingRates();

  assert.equal(w.selectedShipping, '');
  assert.equal(w.canContinue, false);
  assert.equal(w.shippingMessage, 'We could not get delivery options for this address right now. Please try again in a few minutes.');
});

test('a slow answer for an address left behind does not replace the newer one', { skip }, async () => {
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  ratesServer([
    { ok: true, gate, body: { methods: [], message: NONE } },
    { ok: true, body: { methods: [{ key: 'flat_rate_2', cost: 50 }], message: null } },
  ]);
  const w = await wizardWith([{ key: 'flat_rate_1', cost: 100 }]);

  const first = w.selectAddress(2);
  const second = w.refreshShippingRates();
  await second;
  release();
  await first;
  await later();

  assert.equal(w.selectedShipping, 'flat_rate_2');
  assert.equal(w.canContinue, true);
});
