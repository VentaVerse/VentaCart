import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';

// The theme VentaCart ships with may be removed; the suite still passes then.
const file = new URL('../../../resources/themes/default/js/ui/busy.js', import.meta.url);
const skip = !existsSync(file) && 'the default theme is not here';

function element(tagName = 'BUTTON', attrs = {}) {
  const attributes = { ...attrs };
  const classes = new Set();
  return {
    tagName,
    dataset: {},
    attributes,
    classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c) },
    setAttribute: (k, v) => { attributes[k] = String(v); },
    removeAttribute: (k) => { delete attributes[k]; },
    getAttribute: (k) => (k in attributes ? attributes[k] : null),
  };
}

function form(attrs = { method: 'POST' }, button = element()) {
  const f = element('FORM', attrs);
  f.querySelector = () => button;
  return { f, button };
}

const submit = (target, extra = {}) => ({ target, submitter: null, defaultPrevented: false, prevented: false, preventDefault() { this.prevented = true; }, ...extra });

test('a button stays busy until every call on its way has ended', { skip }, async () => {
  const { busy, isBusy } = await import(file);
  const b = element();

  busy(b, true);
  busy(b, true);
  assert.equal(b.attributes['aria-busy'], 'true');
  assert.ok(b.classList.contains('is-busy'));

  busy(b, false);
  assert.ok(isBusy(b), 'One call is still on its way.');
  busy(b, false);
  assert.equal(isBusy(b), false);
  assert.equal(b.attributes['aria-busy'], undefined);
  assert.equal(b.classList.contains('is-busy'), false);
  assert.equal(busy(b, false), 0, 'Never below zero.');
});

test('a POST form marks the pressed button busy and ignores a second submit', { skip }, async () => {
  const { onSubmit, isBusy } = await import(file);
  const { f, button } = form();
  const pressed = element('BUTTON', { name: 'action', value: 'save' });

  const first = submit(f, { submitter: pressed });
  onSubmit(first);
  assert.equal(first.prevented, false, 'The first submit goes ahead.');
  assert.ok(isBusy(pressed), 'The pressed button, not the first one in the form.');
  assert.equal(isBusy(button), false);
  assert.equal(pressed.attributes.disabled, undefined, 'Not disabled, so its name and value are still sent.');

  const second = submit(f, { submitter: pressed });
  onSubmit(second);
  assert.equal(second.prevented, true);
});

test('a submit with no submitter (Enter in a field) marks the form\'s submit button', { skip }, async () => {
  const { onSubmit, isBusy } = await import(file);
  const { f, button } = form({ method: 'post' });
  onSubmit(submit(f));
  assert.ok(isBusy(button));
});

test('GET forms, scripted forms, opted-out forms and new-window forms are left alone', { skip }, async () => {
  const { onSubmit, isBusy } = await import(file);
  const cases = [
    form({ method: 'get' }),
    form({}),
    form({ method: 'POST', target: '_blank' }),
  ];
  const optedOut = form();
  optedOut.f.dataset.noBusy = '';
  cases.push(optedOut);

  for (const { f, button } of cases) {
    const e = submit(f);
    onSubmit(e);
    assert.equal(isBusy(button), false);
    assert.equal(f.dataset.submitting, undefined);
  }

  const scripted = form();
  onSubmit(submit(scripted.f, { defaultPrevented: true }));
  assert.equal(isBusy(scripted.button), false, 'Its own script sends it and shows its own state.');
});

test('a page brought back from history clears busy buttons and held forms', { skip }, async () => {
  const { busy, clearBusy, isBusy } = await import(file);
  const b = element();
  const { f } = form();
  busy(b, true);
  f.dataset.submitting = '1';
  const root = { querySelectorAll: (sel) => (sel.startsWith('form') ? [f] : [b]) };

  clearBusy(root);
  assert.equal(isBusy(b), false);
  assert.equal(b.attributes['aria-busy'], undefined);
  assert.equal(f.dataset.submitting, undefined);
});

test('a busy link turns busy on a plain click and ignores the next one', { skip }, async () => {
  const { onLinkClick, isBusy } = await import(file);
  const link = element('A');
  const click = (extra = {}) => ({ target: { closest: () => link }, button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, defaultPrevented: false, prevented: false, preventDefault() { this.prevented = true; }, ...extra });

  onLinkClick(click({ ctrlKey: true }));
  assert.equal(isBusy(link), false, 'A new tab leaves this page as it is.');

  const first = click();
  onLinkClick(first);
  assert.ok(isBusy(link));
  assert.equal(first.prevented, false);

  const second = click();
  onLinkClick(second);
  assert.equal(second.prevented, true);
});
