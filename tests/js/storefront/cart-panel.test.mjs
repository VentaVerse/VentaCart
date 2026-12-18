import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const panelFile = new URL('../../../resources/themes/default/js/alpine/cart-panel.js', import.meta.url);
const pageFile = new URL('../../../resources/themes/default/js/alpine/cart-page.js', import.meta.url);
const storeFile = new URL('../../../resources/themes/default/js/cart/store.js', import.meta.url);
const skip = !existsSync(panelFile) && 'the default theme is not here';

const line = (id, extra = {}) => ({ id, name: `Demo ${id}`, variant_label: null, price: 100, quantity: 1, line_total: 100, state: 'ok', selected: true, selectable: true, can_change_variation: false, max: null, url: `/product/demo-${id}`, ...extra });
const group = (key, lines) => ({ key, label: key === 'other' ? '' : key, url: null, lines, shipping: null });
const later = (ms = 20) => new Promise((r) => setTimeout(r, ms));

function page(answer = () => null) {
  const asked = [];
  const events = [];
  const listeners = {};
  globalThis.window = {
    dispatchEvent(e) { events.push(e); (listeners[e.type] || []).forEach((fn) => fn(e)); },
    addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
    location: { href: '', reload() {} },
    matchMedia: () => ({ matches: true }),
    innerWidth: 1440,
  };
  globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
  globalThis.document = {
    querySelector: () => ({ content: 'token' }),
    contains: () => true,
    documentElement: { clientWidth: 1440, classList: { add() {}, remove() {} }, style: { setProperty() {}, removeProperty() {} } },
  };
  globalThis.fetch = async (url, init = {}) => {
    const body = init.body ? JSON.parse(init.body) : null;
    asked.push({ method: init.method || 'GET', url, body });
    const reply = (await answer(url, init, body)) ?? { success: true };
    return { ok: reply.status ? reply.status < 400 : true, status: reply.status || 200, json: async () => reply };
  };
  return { asked, events };
}

async function panel(config = {}) {
  const { default: register } = await import(panelFile);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  const p = make({ count: 0, checkoutUrl: '/checkout', ...config });
  const dialog = { open: false, classList: { add() {}, remove() {} }, showModal() { this.open = true; }, close() { this.open = false; }, offsetWidth: 1 };
  const focused = [];
  p.$nextTick = (fn) => Promise.resolve(fn && fn());
  p.$el = { dataset: {}, querySelector: (sel) => (sel === 'dialog' ? dialog : { focus() { focused.push(sel); }, scrollTop: 0 }) };
  p.init();
  return { p, dialog, focused };
}

const click = (extra = {}) => ({ button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, prevented: false, preventDefault() { this.prevented = true; }, ...extra });

test('two quick adds are both sent, one after the other, and each answer is published', { skip }, async () => {
  const order = [];
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  const { asked, events } = page(async (url, init, body) => {
    order.push(`start ${body.quantity}`);
    if (order.length === 1) await gate;
    order.push(`end ${body.quantity}`);
    return { success: true, count: order.length, subtotal: 100, lines: [line(1)], groups: null, line_id: 1 };
  });
  const { add } = await import(storeFile);

  const first = add({ productId: 7, quantity: 1 });
  const second = add({ productId: 7, quantity: 2 });
  await later(10);
  release();
  const results = await Promise.all([first, second]);

  assert.deepEqual(order, ['start 1', 'end 1', 'start 2', 'end 2']);
  assert.equal(asked.length, 2);
  assert.deepEqual(asked[0].body, { product_id: 7, quantity: 1, variant_id: null });
  assert.ok(results.every((r) => r.ok));
  assert.equal(events.filter((e) => e.type === 'cart-updated').length, 2);
});

test('a refused add answers core\'s own words', { skip }, async () => {
  page(() => ({ status: 422, message: 'Only 3 available (you already have 2 in your cart).' }));
  const { add } = await import(storeFile);

  assert.deepEqual(await add({ productId: 7 }), { ok: false, message: 'Only 3 available (you already have 2 in your cart).' });
});

test('a lost connection is said plainly', { skip }, async () => {
  page();
  globalThis.fetch = async () => { throw new TypeError('Failed to fetch'); };
  const { add } = await import(storeFile);

  const result = await add({ productId: 7 });

  assert.equal(result.ok, false);
  assert.match(result.message, /connection/);
});

test('the line core names in its answer is the one put first', { skip }, async () => {
  const { events } = page();
  const { added } = await import(storeFile);

  added({ line_id: 41 }, null);

  assert.deepEqual(events.at(-1).detail, { lineId: 41, opener: null });
});

test('after adding, the panel opens with the line just added first and lines that cannot be bought last', { skip }, async () => {
  page();
  const { p, dialog, focused } = await panel();

  window.dispatchEvent(new CustomEvent('cart-updated', { detail: {
    count: 4, subtotal: 300, groups: null, source: 'elsewhere',
    lines: [line(1), line(2, { state: 'out', selectable: false, selected: false, note: 'Out of stock' }), line(3, { variant_label: 'Blue / S' }), line(4)],
  } }));
  window.dispatchEvent(new CustomEvent('cart-added', { detail: { lineId: 3, opener: null } }));
  await later(40);

  assert.equal(dialog.open, true);
  assert.equal(p.itemCount, 4, 'The heading counts what the header counts.');
  assert.deepEqual(p.panelLines.map((l) => l.id), [3, 1, 4, 2]);
  assert.equal(p.count, 3, 'Checkout counts the ticked lines.');
  assert.equal(p.live, 'Added Demo 3, Blue / S to cart');
  assert.ok(focused.includes('[data-panel-title]'));
});

test('groups keep their headers, the line just added first in its group', { skip }, async () => {
  page();
  const { p } = await panel();

  p.take({ count: 4, subtotal: 0, lines: [line(1), line(2, { state: 'gone', selectable: false, selected: false, url: null }), line(3), line(4)], groups: [group('other', [4]), group('Demo Shop', [1, 2, 3])] });
  p.newId = 3;

  assert.deepEqual(p.shownGroups().map((g) => p.groupTitle(g)), ['Other items', 'Demo Shop']);
  assert.deepEqual(p.shownGroups().map((g) => p.panelLinesOf(g).map((l) => l.id)), [[4], [3, 1, 2]]);
  assert.deepEqual(p.shownOrder().map((l) => l.id), [4, 3, 1, 2]);
});

test('the cart icon opens the panel with the cart as the server has it', { skip }, async () => {
  const { asked } = page((url) => (url === '/cart/mini' ? { items: [line(5)], subtotal: 100, count: 1, groups: null } : null));
  const { p, dialog } = await panel({ count: 1 });

  assert.equal(p.loaded, false);
  window.dispatchEvent(new CustomEvent('cart-panel-open', { detail: { opener: null } }));
  await later();

  assert.equal(dialog.open, true);
  assert.deepEqual(asked.map((a) => a.url), ['/cart/mini']);
  assert.deepEqual(p.lines.map((l) => l.id), [5]);
});

test('ticking and quantities draw the server\'s answer, totals included', { skip }, async () => {
  const { asked } = page((url) => (url === '/cart/selection'
    ? { success: true, count: 2, subtotal: 0, lines: [line(1, { selected: false, quantity: 2, line_total: 200 })], groups: null }
    : { success: true, count: 3, subtotal: 330, lines: [line(1, { quantity: 3, line_total: 330 })], groups: null, stock_warning: 'Only 3 available in stock.' }));
  const { p } = await panel();
  p.take({ count: 2, subtotal: 200, lines: [line(1, { quantity: 2, line_total: 200 })], groups: null });

  await p.tick(p.lines[0], false);
  assert.deepEqual(asked.at(-1).body, { items: [1], selected: false });
  assert.equal(p.subtotal, 0);
  assert.equal(p.canCheckout, false);

  await p.setLineQty(p.lines[0], 9);
  assert.equal(p.lines[0].line_total, 330, 'The total is the server\'s, not worked out here.');
  assert.equal(p.itemCount, 3);
  assert.equal(p.lineWarning(p.lines[0]), 'Only 3 available in stock.');
});

test('removing the last line shows the empty cart and moves focus to Continue shopping', { skip }, async () => {
  page(() => ({ success: true, count: 0, subtotal: 0, lines: [], groups: null }));
  const { p, focused } = await panel();
  p.take({ count: 1, subtotal: 100, lines: [line(1)], groups: null });
  p.open(null, false, false);

  await p.remove(p.lines[0]);

  assert.equal(p.lines.length, 0);
  assert.ok(focused.includes('[data-fk="shop"]'));
});

for (const [name, make] of [['panel', async () => (await panel()).p], ['cart page', async () => {
  const { default: register } = await import(pageFile);
  let fn;
  register({ data: (n, f) => { fn = f; } });
  const c = fn({ lines: [], subtotal: 0, checkoutUrl: '/checkout' });
  c.$nextTick = (f) => Promise.resolve(f && f());
  c.rootEl = { querySelector: () => null };
  return c;
}]]) {
  test(`the ${name}'s checkout holds until a change still being saved is answered`, { skip }, async () => {
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    page(async (url) => {
      if (url === '/cart/selection') {
        await gate;
        return { success: true, count: 2, subtotal: 100, lines: [line(1), line(2, { selected: false })], groups: null };
      }
      return null;
    });
    const c = await make();
    c.take({ count: 2, subtotal: 200, lines: [line(1), line(2)], groups: null });

    const untick = c.tick(c.lines[1], false);
    const event = click();
    const going = c.checkout(event);
    await later();
    assert.equal(event.prevented, true);
    assert.equal(window.location.href, '', 'Nothing happens before the untick is saved.');

    release();
    await Promise.all([untick, going]);
    assert.equal(window.location.href, '/checkout');
  });
}

test('checkout stops when the saved answer leaves nothing ticked', { skip }, async () => {
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  page(async () => {
    await gate;
    return { success: true, count: 1, subtotal: 0, lines: [line(1, { selected: false })], groups: null };
  });
  const { p } = await panel();
  p.take({ count: 1, subtotal: 100, lines: [line(1)], groups: null });

  const qty = p.setLineQty(p.lines[0], 2);
  const going = p.checkout(click());
  release();
  await Promise.all([qty, going]);

  assert.equal(window.location.href, '');
});

test('a click with a modifier key is left to the browser', { skip }, async () => {
  page();
  const { p } = await panel({ checkoutUrl: '/account/login?redirect=checkout' });
  p.take({ count: 1, subtotal: 100, lines: [line(1)], groups: null });

  const ctrl = click({ ctrlKey: true });
  await p.checkout(ctrl);
  assert.equal(ctrl.prevented, false);
  assert.equal(window.location.href, '');

  await p.checkout(click());
  assert.equal(window.location.href, '/account/login?redirect=checkout', 'The sign-in rule it was given.');
});

test('a page brought back from history closes the panel', { skip }, async () => {
  page();
  const { p, dialog } = await panel();
  p.open(null, false, false);
  assert.equal(dialog.open, true);

  window.dispatchEvent(Object.assign(new CustomEvent('pageshow'), { persisted: true }));

  assert.equal(dialog.open, false);
  assert.equal(p.isOpen, false);
});

test('an answer the panel asked for is not drawn twice; others\' answers are', { skip }, async () => {
  page();
  const { p } = await panel();
  const before = p.lines;

  window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: 1, lines: [line(1)], source: p.uid } }));
  assert.equal(p.lines, before);
  window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: 2, lines: [line(1), line(2)], source: 'cart-page' } }));
  assert.equal(p.lines.length, 2);
  window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: 3, source: 'checkout' } }));
  assert.equal(p.lines.length, 2, 'A count alone leaves the lines as they are.');
});

test('a read asked for before a change is answered before it, so an old cart is never drawn last', { skip }, async () => {
  const order = [];
  page(async (url, init) => {
    if (url === '/cart/mini') {
      await later(30);
      order.push('read');
      return { items: [line(1)], subtotal: 100, count: 1, groups: null };
    }
    order.push(init.method);
    return { success: true, count: 1, subtotal: 0, groups: null, lines: [line(1, { selected: false })] };
  });
  const { p } = await panel({ lines: [line(1)], subtotal: 100, count: 1 });
  p.open(null, true, true);
  await p.tick(p.lines[0], false);
  await later(60);

  assert.deepEqual(order, ['read', 'PATCH']);
  assert.equal(p.lines[0].selected, false);
  assert.equal(p.subtotal, 0);
});

// A stand-in for the pressed button: what the busy helper reads and writes.
function pressed() {
  const classes = new Set();
  const attributes = {};
  return {
    dataset: {},
    attributes,
    classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c) },
    setAttribute: (k, v) => { attributes[k] = String(v); },
    removeAttribute: (k) => { delete attributes[k]; },
  };
}

test('checkout shows the pressed button busy from the press until the page leaves, and a second press does nothing', { skip }, async () => {
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  page(async (url) => {
    if (url === '/cart/1') {
      await gate;
      return { success: true, count: 1, subtotal: 200, lines: [line(1, { quantity: 2, line_total: 200 })], groups: null };
    }
    return null;
  });
  const { p } = await panel();
  p.take({ count: 1, subtotal: 100, lines: [line(1)], groups: null });
  const button = pressed();

  const qty = p.setLineQty(p.lines[0], 2);
  const going = p.checkout(click({ currentTarget: button }));
  await later();
  assert.equal(button.attributes['aria-busy'], 'true', 'Busy while the saved quantity is still on its way.');
  assert.ok(button.classList.contains('is-busy'));
  assert.equal(window.location.href, '');

  const again = click({ currentTarget: button });
  await p.checkout(again);
  assert.equal(again.prevented, true, 'The link is still not followed by the browser.');
  assert.equal(button.dataset.busyCount, '1', 'The second press adds nothing.');

  release();
  await Promise.all([qty, going]);
  assert.equal(window.location.href, '/checkout');
  assert.equal(button.attributes['aria-busy'], 'true', 'Still busy while the next page loads.');

  window.dispatchEvent(Object.assign(new CustomEvent('pageshow'), { persisted: true }));
  assert.equal(p.leaving, false, 'Brought back from history, Checkout can be pressed again.');
});

test('checkout that stops with nothing ticked takes the busy state back', { skip }, async () => {
  page(async () => ({ success: true, count: 1, subtotal: 0, lines: [line(1, { selected: false })], groups: null }));
  const { p } = await panel();
  p.take({ count: 1, subtotal: 100, lines: [line(1)], groups: null });
  const button = pressed();

  const qty = p.setLineQty(p.lines[0], 2);
  await Promise.all([qty, p.checkout(click({ currentTarget: button }))]);

  assert.equal(window.location.href, '');
  assert.equal(button.attributes['aria-busy'], undefined);
  assert.equal(p.leaving, false);
});

test('a second press on Remove sends nothing while the first is on its way', { skip }, async () => {
  let release;
  const gate = new Promise((resolve) => { release = resolve; });
  const { asked } = page(async (url, init) => {
    if (init.method === 'DELETE') await gate;
    return { success: true, count: 1, subtotal: 100, lines: [line(2)], groups: null };
  });
  const { p } = await panel();
  p.take({ count: 2, subtotal: 200, lines: [line(1), line(2)], groups: null });
  const first = p.lines[0];

  const removing = p.remove(first);
  assert.ok(p.isRemoving(first), 'The line shows it is being removed at once.');
  await p.remove(first);
  await p.setQty(first, 3);
  release();
  await removing;

  assert.deepEqual(asked.filter((r) => r.method !== 'GET').map((r) => `${r.method} ${r.url}`), ['DELETE /cart/1']);
  assert.deepEqual(p.lines.map((l) => l.id), [2]);
  assert.deepEqual(p.removing, []);
});

test('a removal that fails brings the line back as it was', { skip }, async () => {
  page(async (url, init) => {
    if (init.method === 'DELETE') return { status: 500, success: false };
    return { items: [line(1), line(2)], subtotal: 200, count: 2, groups: null };
  });
  const { p } = await panel();
  p.take({ count: 2, subtotal: 200, lines: [line(1), line(2)], groups: null });

  await p.remove(p.lines[0]);

  assert.deepEqual(p.lines.map((l) => l.id), [1, 2]);
  assert.equal(p.isRemoving(p.lines[0]), false);
});
