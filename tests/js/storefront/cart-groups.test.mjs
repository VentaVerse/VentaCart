import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const file = new URL('../../../resources/themes/default/js/alpine/cart-page.js', import.meta.url);
const skip = !existsSync(file) && 'the default theme is not here';

const line = (id, extra = {}) => ({ id, name: `Demo ${id}`, price: 100, quantity: 1, line_total: 100, state: 'ok', selected: true, selectable: true, max: null, ...extra });
const group = (key, lines, extra = {}) => ({ key, label: key === 'other' ? '' : key, url: null, lines, shipping: null, ...extra });

async function cart(lines, groups = null) {
  const { default: register } = await import(file);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  const page = make({ lines: lines.map((l) => (typeof l === 'number' ? line(l) : l)), subtotal: 0, groups });
  page.$nextTick = (fn) => Promise.resolve(fn && fn());
  page.rootEl = { querySelector: () => null };
  return page;
}

function server(answer) {
  const asked = [];
  globalThis.window = { dispatchEvent() {}, location: { reload() {} }, matchMedia: () => ({ matches: true }) };
  globalThis.CustomEvent = class { constructor(type, init) { this.type = type; this.detail = init?.detail; } };
  globalThis.document = { querySelector: () => ({ content: 'token' }), documentElement: { classList: { add() {}, remove() {} } } };
  globalThis.fetch = async (url, init = {}) => {
    asked.push(`${init.method || 'GET'} ${url}`);
    const body = answer(url, init);
    return { ok: true, status: 200, json: async () => body };
  };
  return asked;
}

test('each line is listed once, under its group, with lines that cannot be bought last', { skip }, async () => {
  const page = await cart([line(1, { state: 'out' }), 2, 3], [group('other', [2]), group('Demo Shop', [1, 3])]);

  assert.deepEqual(page.shownGroups().map((g) => page.linesOf(g).map((i) => i.id)), [[2], [3, 1]]);
  assert.deepEqual(page.shownGroups().map((g) => page.groupTitle(g)), ['Other items', 'Demo Shop']);
  assert.deepEqual(page.readingOrder().map((l) => l.id), [2, 3, 1]);
});

test('a group goes with its last line, and lines left alone lose their heading', { skip }, async () => {
  server(() => ({ success: true, count: 1, subtotal: 100, lines: [line(2)], groups: [group('other', [2])] }));
  const page = await cart([1, 2], [group('other', [2]), group('Demo Shop', [1])]);

  await page.remove(page.lines[0]);

  assert.deepEqual(page.shownGroups().map((g) => g.key), ['other']);
  assert.equal(page.groupTitle(page.shownGroups()[0]), '');
});

test('a new quantity draws the groups the server answers, for what they say about shipping', { skip }, async () => {
  const shipping = { label: 'Shipping', amount: 240, note: null };
  const asked = server(() => ({ success: true, count: 2, subtotal: 200, lines: [line(1, { quantity: 2, line_total: 200 })], groups: [group('Demo Shop', [1], { shipping })] }));
  const page = await cart([1], [group('Demo Shop', [1], { shipping: { ...shipping, amount: 120 } })]);

  await page.setQty(page.lines[0], 2);

  assert.deepEqual(asked, ['PATCH /cart/1']);
  assert.equal(page.groups[0].shipping.amount, 240);
  assert.equal(page.subtotal, 200);
});

test('a group with a title ticks and unticks its own buyable lines', { skip }, async () => {
  const sent = [];
  server((url, init) => { sent.push(JSON.parse(init.body)); return { success: true }; });
  const page = await cart([1, line(2, { selected: false }), line(3, { state: 'gone', selectable: false, selected: false }), 4], [group('Demo Shop', [1, 2, 3]), group('other', [4])]);
  const shop = page.groups[0];

  assert.equal(page.groupMixed(shop), true);
  await page.toggleGroup(shop);

  assert.deepEqual(sent, [{ items: [1, 2], selected: true }]);
  assert.equal(page.groupChecked(shop), true);
  assert.equal(page.lines[3].selected, true, 'Another group is left alone.');
});
