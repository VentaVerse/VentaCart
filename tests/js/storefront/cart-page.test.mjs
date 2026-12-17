import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const file = new URL('../../../resources/themes/default/js/alpine/cart-page.js', import.meta.url);
const skip = !existsSync(file) && 'the default theme is not here';

const line = (id, extra = {}) => ({ id, name: `Demo ${id}`, price: 100, quantity: 1, line_total: 100, state: 'ok', selected: true, selectable: true, can_change_variation: false, max: null, ...extra });

async function cart(lines, subtotal = 0) {
  const { default: register } = await import(file);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  const page = make({ lines, subtotal, checkoutUrl: '/checkout' });
  page.$nextTick = (fn) => Promise.resolve(fn && fn());
  page.rootEl = { querySelector: () => null };
  return page;
}

function server(answer) {
  const asked = [];
  globalThis.window = { dispatchEvent() {}, location: { reload() {}, href: '' }, matchMedia: () => ({ matches: true }) };
  globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
  globalThis.document = { querySelector: () => ({ content: 'token' }), documentElement: { classList: { add() {}, remove() {} } } };
  globalThis.fetch = async (url, init = {}) => {
    const body = init.body ? JSON.parse(init.body) : null;
    asked.push({ method: init.method || 'GET', url, body });
    const reply = answer(url, init, body) ?? { success: true };
    return { ok: reply.status ? reply.status < 400 : true, status: reply.status || 200, json: async () => reply };
  };
  return asked;
}

test('lines that cannot be bought are listed apart, short lines stay', { skip }, async () => {
  const page = await cart([line(1), line(2, { state: 'short' }), line(3, { state: 'out' }), line(4, { state: 'variation' }), line(5, { state: 'gone' })]);

  assert.deepEqual(page.activeLines.map((l) => l.id), [1, 2]);
  assert.deepEqual(page.offLines.map((l) => l.id), [3, 4, 5]);
  assert.deepEqual(page.readingOrder().map((l) => l.id), [1, 2, 3, 4, 5]);
});

test('select all ticks every buyable line, then unticks them', { skip }, async () => {
  const asked = server(() => null);
  const page = await cart([line(1, { selected: false }), line(2), line(3, { state: 'out', selectable: false, selected: false })]);

  assert.equal(page.allMixed, true);
  assert.equal(page.allChecked, false);
  await page.toggleAll();
  assert.deepEqual(asked.at(-1).body, { items: [1, 2], selected: true });
  assert.equal(page.allChecked, true);
  assert.equal(page.count, 2);

  await page.toggleAll();
  assert.deepEqual(asked.at(-1).body, { items: [1, 2], selected: false });
  assert.equal(page.count, 0);
  assert.equal(page.canCheckout, false);
});

test('the page draws what the server answers', { skip }, async () => {
  server(() => ({ success: true, count: 3, subtotal: 250, lines: [line(1, { selected: false }), line(2, { price: 125, quantity: 2, line_total: 250 })] }));
  const page = await cart([line(1), line(2)], 300);

  await page.tick(page.lines[0], false);

  assert.equal(page.subtotal, 250);
  assert.equal(page.lines[1].line_total, 250);
  assert.equal(page.count, 1);
});

test('a failed write draws the cart as the server has it', { skip }, async () => {
  const asked = server((url) => (url === '/cart/mini'
    ? { items: [line(1, { selected: false })], subtotal: 0, count: 1 }
    : { status: 403, success: false }));
  const page = await cart([line(1, { selected: false })]);

  await page.tick(page.lines[0], true);

  assert.deepEqual(asked.map((a) => a.url), ['/cart/selection', '/cart/mini']);
  assert.equal(page.lines[0].selected, false);
});

test('raising a quantity stops at what is left; a line over it can come down', { skip }, async () => {
  const asked = server(() => ({ success: true }));
  const page = await cart([line(1, { quantity: 2, max: 3 }), line(2, { state: 'short', quantity: 5, max: 2, selectable: false, selected: false })]);

  await page.setQty(page.lines[0], 9);
  assert.equal(asked.at(-1).body.quantity, 3);
  assert.equal(page.plusDisabled(page.lines[0]), true);
  await page.step(page.lines[0], 1);
  assert.equal(asked.length, 1, 'At the limit, plus does nothing.');

  await page.setQty(page.lines[1], 4);
  assert.equal(asked.at(-1).body.quantity, 4);
  await page.setQty(page.lines[1], 0);
  assert.equal(asked.at(-1).body.quantity, 1, 'Never below one.');
});

test('writes go out one after another', { skip }, async () => {
  const order = [];
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  globalThis.window = { dispatchEvent() {}, location: { reload() {} }, matchMedia: () => ({ matches: true }) };
  globalThis.CustomEvent = class { constructor(type, init) { this.detail = init?.detail; } };
  globalThis.document = { querySelector: () => ({ content: 'token' }) };
  globalThis.fetch = async (url, init) => {
    order.push(`start ${init.method} ${url}`);
    if (init.method === 'PATCH') await gate;
    order.push(`end ${init.method} ${url}`);
    return { ok: true, status: 200, json: async () => ({ success: true }) };
  };
  const page = await cart([line(1), line(2)]);

  const first = page.tick(page.lines[0], false);
  const second = page.remove(page.lines[1]);
  await new Promise((r) => setTimeout(r, 10));
  release();
  await Promise.all([first, second]);

  assert.deepEqual(order, ['start PATCH /cart/selection', 'end PATCH /cart/selection', 'start DELETE /cart/2', 'end DELETE /cart/2']);
});

test('checkout waits for pending writes and goes nowhere with nothing ticked', { skip }, async () => {
  server(() => ({ success: true }));
  const page = await cart([line(1)]);

  await page.checkout();
  assert.equal(globalThis.window.location.href, '/checkout');

  globalThis.window.location.href = '';
  page.lines[0].selected = false;
  await page.checkout();
  assert.equal(globalThis.window.location.href, '');
});

test('the variation window offers values in stock with the other choices', { skip }, async () => {
  const data = {
    line: { id: 1, variant_id: 10, quantity: 1 },
    name: 'Demo Shirt', image_url: '/img/shirt.webp',
    types: [{ id: 1, name: 'Color', values: [{ id: 11, name: 'Blue' }, { id: 12, name: 'Sand' }] }, { id: 2, name: 'Size', values: [{ id: 21, name: 'S' }, { id: 22, name: 'L' }] }],
    variants: [
      { id: 10, values: [11, 21], label: 'Blue / S', price: 300, stock: 'in', left: null, image_url: '/img/blue.webp' },
      { id: 11, values: [11, 22], label: 'Blue / L', price: 350, stock: 'low', left: 2, image_url: '/img/blue.webp' },
      { id: 12, values: [12, 21], label: 'Sand / S', price: 300, stock: 'in', left: null, image_url: '/img/sand.webp' },
      { id: 13, values: [12, 22], label: 'Sand / L', price: 350, stock: 'out', left: null, image_url: '/img/sand.webp' },
    ],
    current: [11, 21],
  };
  const asked = server((url) => (url === '/cart/1/variations'
    ? { success: true, data }
    : { success: true, line_id: 1, merged: false, count: 1, subtotal: 350, lines: [line(1, { price: 350, line_total: 350 })] }));
  const page = await cart([line(1, { can_change_variation: true, variant_label: 'Blue / S' })]);
  const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; }, querySelector: () => null };
  page.rootEl = { querySelector: (sel) => (sel === '[data-cart-sheet]' ? dialog : null) };

  await page.openVariations(page.lines[0], { getAttribute: () => 'var-1' });
  assert.equal(dialog.open, true);
  assert.deepEqual(page.sheet.sel, { 1: 11, 2: 21 });
  assert.equal(page.sheetStock.text, 'In stock');

  page.choose(1, 12);
  assert.equal(page.valueAvailable(2, 22), false, 'Sand comes in S only.');
  assert.equal(page.sheetVariant.id, 12);

  page.choose(1, 11);
  page.choose(2, 22);
  assert.deepEqual([page.sheetStock.level, page.sheetStock.text], ['low', 'Only 2 left']);
  assert.equal(page.sheetPrice, 350);
  assert.equal(page.sheetImage, '/img/blue.webp');
  assert.equal(page.canConfirm, true);

  await page.confirmSheet();
  assert.deepEqual(asked.at(-1), { method: 'PATCH', url: '/cart/1/variation', body: { variant_id: 11 } });
  assert.equal(dialog.open, false);
  assert.equal(page.sheet, null);
  assert.equal(page.subtotal, 350);
  assert.equal(page.flashId, 1);
});

test('a refused variation keeps the window open with the reason', { skip }, async () => {
  const data = { line: { id: 1, variant_id: null, quantity: 1 }, name: 'Demo Shirt', image_url: null, types: [{ id: 1, name: 'Size', values: [{ id: 21, name: 'S' }] }], variants: [{ id: 10, values: [21], label: 'S', price: 300, stock: 'in', left: null, image_url: null }], current: [] };
  server((url) => (url === '/cart/1/variations' ? { success: true, data } : { status: 422, message: 'That option is out of stock.' }));
  const page = await cart([line(1, { state: 'variation', can_change_variation: true })]);
  const dialog = { open: false, showModal() { this.open = true; }, close() { this.open = false; }, querySelector: () => null };
  page.rootEl = { querySelector: (sel) => (sel === '[data-cart-sheet]' ? dialog : null) };

  await page.openVariations(page.lines[0], null);
  assert.equal(page.sheetStock.text, 'Choose a size');
  assert.equal(page.canConfirm, false);
  page.choose(1, 21);
  await page.confirmSheet();

  assert.equal(dialog.open, true);
  assert.equal(page.sheet.error, 'That option is out of stock.');
});
