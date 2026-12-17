import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const file = new URL('../../../resources/themes/default/js/alpine/cart-page.js', import.meta.url);
const skip = !existsSync(file) && 'the default theme is not here';

const line = (id) => ({ id, name: `Demo ${id}`, price: 100, quantity: 1 });
const group = (key, lines, extra = {}) => ({ key, label: key === 'other' ? '' : key, url: null, lines, shipping: null, ...extra });

async function cart(ids, groups) {
  const { default: register } = await import(file);
  let make;
  register({ data: (name, fn) => { make = fn; } });
  return make(ids.map(line), ids.length * 100, [], [], groups);
}

function answers(mini) {
  const asked = [];
  globalThis.window = { dispatchEvent() {}, location: { reload() {} } };
  globalThis.document = { querySelector: () => ({ content: 'token' }) };
  globalThis.fetch = async (url) => {
    asked.push(url);
    const body = url === '/cart/mini' ? mini() : { success: true, count: 1, subtotal: 100, price: 100 };
    return { json: async () => body };
  };
  return asked;
}

test('each line is listed once, under its group', { skip }, async () => {
  const page = await cart([1, 2, 3], [group('other', [2]), group('Demo Shop', [1, 3])]);

  assert.deepEqual(page.shownGroups().map((g) => page.linesOf(g).map((i) => i.id)), [[2], [1, 3]]);
  assert.deepEqual(page.shownGroups().map((g) => page.groupTitle(g)), ['Other items', 'Demo Shop']);
});

test('a group goes with its last line, and lines left alone lose their heading', { skip }, async () => {
  answers(() => ({ groups: [group('other', [2])] }));
  const page = await cart([1, 2], [group('other', [2]), group('Demo Shop', [1])]);

  await page.removeItem(page.items[0]);

  assert.deepEqual(page.shownGroups().map((g) => g.key), ['other']);
  assert.equal(page.groupTitle(page.shownGroups()[0]), '');
});

test('a new quantity reads the groups again, for what they say about shipping', { skip }, async () => {
  const shipping = { label: 'Shipping', amount: 240, note: null };
  const asked = answers(() => ({ groups: [group('Demo Shop', [1], { shipping })] }));
  const page = await cart([1], [group('Demo Shop', [1], { shipping: { ...shipping, amount: 120 } })]);

  await page.setQty(page.items[0], 2);

  assert.deepEqual(asked, ['/cart/1', '/cart/mini']);
  assert.equal(page.groups[0].shipping.amount, 240);
});

test('an answer without groups, or that misses a line on the page, changes nothing', { skip }, async () => {
  const first = [group('Demo Shop', [1, 2])];
  for (const groups of [null, [group('Demo Shop', [1])]]) {
    answers(() => ({ groups }));
    const page = await cart([1, 2], first);
    await page.setQty(page.items[0], 2);
    assert.equal(page.groups, first);
  }
});

test('a plain cart never asks for groups', { skip }, async () => {
  const asked = answers(() => ({ groups: null }));
  const page = await cart([1], undefined);

  await page.setQty(page.items[0], 2);

  assert.deepEqual(asked, ['/cart/1']);
});
