/* One kind of saved item: a narrow list (search, Add, a row per item with its sample) and the
   editor with the full remaining width (a small sample on top, then the fields; Save and
   Discard always in reach). Every pick of a variable or style is a picker: Inherit first,
   showing what it resolves to, then the saved items, then + New; its edit button opens the
   same editor in a popup, one level deep. Deleting asks once; the Default cannot be deleted,
   and whatever pointed at a deleted item reads its type's Default from then on. */
import { esc, icon, h, clone, same, toast, api, modal, confirmDelete, parseColor, colorCss, fontMeta, fonts, weightName, setFonts } from './util.js';
import * as M from './model.js';
import { rowSample, editorSample, hasSample, valueText, lead, roleLead } from './samples.js';

const SCREENS = [['desktop', 'Desktop', 'monitor'], ['laptop', 'Laptop', 'laptop'], ['tablet', 'Tablet', 'tablet'], ['phone', 'Phone', 'phone']];

let B, root, pageType;
let ed = null; // the editor on the page: { t, id (null while new), draft: { name, settings }, orig, errors, bad }
let pop = null; // the editor in the popup: same shape plus { el, onSaved, parent }
let query = '';
let busy = false;

const narrow = () => window.matchMedia('(max-width: 1179px)').matches;
const T = (t) => M.type(t);
const cur = () => pop || ed;
const dirtyOf = (e) => !!e && (e.id === null || e.bad || !same(e.draft, e.orig));
const itemUrl = (t, id, tail) => B.urls.items.replace('__type__', t) + (id ? '/' + id : '') + (tail || '');

export function startWorkspace(el, boot) {
  B = boot;
  root = el;
  pageType = boot.type;
  setFonts(boot.fonts);
  M.init(boot);
  root.className = 'xp-work xp-work--' + pageType + (M.isStyle(pageType) ? ' xp-work--style' : '');
  root.innerHTML = '<div class="xp-col"><div class="xp-tools"><label class="xp-search">' + icon('search') + '<span class="sr-only">Search ' + esc(T(pageType).label.toLowerCase()) + '</span>' +
    '<input type="search" class="input" id="xp-q" placeholder="Search" autocomplete="off"></label>' +
    '<button type="button" class="btn btn--primary" data-add aria-label="Add ' + esc(T(pageType).one) + '">' + icon('plus') + '<span>Add</span></button></div>' +
    '<div class="xp-lists" id="xp-lists"></div></div><aside class="xp-pane" id="xp-pane" aria-label="Edit"></aside>';
  root.querySelector('#xp-q').addEventListener('input', (e) => { query = e.target.value; renderList(); });
  root.addEventListener('click', listClick);
  root.querySelector('#xp-pane').addEventListener('click', (e) => { if (e.target === e.currentTarget) back(); });
  window.addEventListener('beforeunload', (e) => { if (dirtyOf(ed) || dirtyOf(pop)) { e.preventDefault(); e.returnValue = ''; } });
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 's' && cur()) { e.preventDefault(); if (dirtyOf(cur())) save(); }
  });
  window.addEventListener('resize', fitPane);
  window.addEventListener('scroll', fitPane, { passive: true });
  renderList();
  const first = (boot.selected && M.find(pageType, boot.selected)) || M.list(pageType)[0];
  if (first && (!narrow() || boot.selected)) open(pageType, first.id, true); else renderPane();
}

/* ------------------------------------------------------------------ list */
function renderList() {
  const t = pageType;
  const q = query.trim().toLowerCase();
  const all = M.list(t);
  const rows = all.filter((v) => !q || v.name.toLowerCase().includes(q) || valueText(t, v).toLowerCase().includes(q));
  let body;
  if (!rows.length) body = '<div class="empty"><p class="empty__title">No ' + esc(T(t).label.toLowerCase()) + ' match "' + esc(query.trim()) + '"</p><button type="button" class="btn btn--secondary empty__act" data-clear>Clear search</button></div>';
  else body = '<ul class="xp-rows">' + rows.map((v) => rowHTML(t, v)).join('') + '</ul>';
  root.querySelector('#xp-lists').innerHTML = '<section class="sheet xp-list"><header class="xp-list__head"><h2 class="sheet__title">' + esc(T(t).label) + '</h2></header>' + body + '</section>';
}
function rowHTML(t, v) {
  const on = ed && ed.t === t && ed.id === v.id;
  const val = M.isStyle(t) || t === 'color_scheme' || t === 'font' ? '' : valueText(t, v);
  return '<li class="xp-row' + (on ? ' is-on' : '') + '" data-id="' + v.id + '">' +
    '<button type="button" class="xp-row__main" data-edit' + (on ? ' aria-current="true"' : '') + '><span class="xp-row__sample">' + rowSample(t, v) + '</span>' +
    '<span class="xp-row__text"><span class="xp-row__line"><span class="xp-row__name">' + esc(v.name) + '</span></span>' + (val ? '<span class="xp-row__sub"><span class="xp-row__val">' + esc(val) + '</span></span>' : '') + '</span></button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xp-row__menu" data-menu aria-label="More for ' + esc(v.name) + '" aria-haspopup="menu">' + icon('dots') + '</button></li>';
}

async function listClick(e) {
  if (e.target.closest('#xp-pane')) return;
  if (e.target.closest('[data-add]')) { if (await leaveOk()) open(pageType, null); return; }
  if (e.target.closest('[data-clear]')) { query = ''; const q = root.querySelector('#xp-q'); q.value = ''; renderList(); q.focus(); return; }
  const row = e.target.closest('.xp-row');
  if (!row) return;
  const id = +row.dataset.id, v = M.find(pageType, id);
  if (!v) return;
  const menuBtn = e.target.closest('[data-menu]');
  if (menuBtn) {
    menu(menuBtn, [
      { label: 'Edit', icon: 'pencil', run: async () => { if (ed && ed.id === id) { if (narrow()) openSheet(); return; } if (await leaveOk()) open(pageType, id); } },
      { label: 'Duplicate', icon: 'copy', run: () => duplicate(pageType, id) },
      ...(v.is_default ? [] : ['sep', { label: 'Delete', icon: 'trash', bad: true, run: () => del(pageType, id) }]),
    ]);
    return;
  }
  if (e.target.closest('[data-edit]')) {
    if (ed && ed.id === id) { if (narrow()) openSheet(); return; }
    if (await leaveOk()) open(pageType, id);
  }
}

/* ------------------------------------------------------------------ actions */
async function leaveOk(e) {
  e = e || ed;
  if (!dirtyOf(e)) return true;
  const r = await modal({
    title: 'Discard changes?',
    body: '<p class="xj-confirm-line">' + esc(e.id === null ? 'The new ' + T(e.t).one + ' is not saved.' : 'Changes to ' + e.orig.name + ' are not saved.') + '</p>',
    buttons: [{ id: 'no', label: 'Keep editing' }, { id: 'yes', label: 'Discard', kind: 'danger-confirm' }],
  });
  return r === 'yes';
}

async function duplicate(t, id) {
  if (busy || !(await leaveOk())) return;
  busy = true;
  const r = await api('POST', itemUrl(t, id, '/duplicate'));
  busy = false;
  if (!r.ok) { failed(r); return; }
  M.put(t, r.body.data);
  open(t, r.body.data.id);
  renderList();
  toast(r.body.message);
}

async function del(t, id) {
  const v = M.find(t, id);
  if (!v || v.is_default || !(await confirmDelete(v.name))) return;
  const order = M.list(t), at = order.findIndex((x) => x.id === id);
  const r = await api('DELETE', itemUrl(t, id));
  if (!r.ok && r.status !== 404) { failed(r); return; }
  M.remove(t, id);
  if (ed && ed.t === t && ed.id === id) {
    ed = null;
    const next = M.list(t)[Math.min(at, M.list(t).length - 1)];
    if (next && !narrow()) open(t, next.id, true); else { closeSheet(); renderPane(); }
  } else if (ed) renderPane();
  renderList();
  toast('Deleted ' + v.name);
}

function failed(r) {
  if (r.status === 0) toast('Could not reach the store. Check the connection and try again.', 'bad');
  else if (r.status === 419) toast('The page expired. Reload it and try again.', 'bad');
  else toast((r.body && r.body.message) || 'Something went wrong. Try again.', 'bad');
}

/* ------------------------------------------------------------------ editor */
function open(t, id, quiet) {
  const v = id ? M.find(t, id) : null;
  const draft = v ? { name: v.name, settings: clone(v.settings) } : { name: '', settings: clone(B.starting[t]) };
  if (!v && t === 'color_scheme') Object.keys(draft.settings).forEach((k) => { draft.settings[k] = (M.def('color') || {}).id || null; });
  ed = { t, id: v ? v.id : null, draft, orig: clone(draft), errors: {}, bad: false };
  if (v) history.replaceState(null, '', location.pathname + '?item=' + v.id);
  renderPane();
  root.querySelectorAll('.xp-row').forEach((r) => {
    const on = +r.dataset.id === ed.id;
    r.classList.toggle('is-on', on);
    const b = r.querySelector('[data-edit]');
    if (on) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
  });
  if (narrow()) openSheet();
  else if (!quiet && id === null) { const f = root.querySelector('#xe-name'); if (f) f.focus(); }
}

function paneOf(e) { return e === pop ? pop.el.querySelector('.xp-pane--pop') : root.querySelector('#xp-pane'); }

function renderPane(e) {
  e = e || ed;
  const pane = e ? paneOf(e) : root.querySelector('#xp-pane');
  if (!pane) return;
  if (!e) {
    pane.innerHTML = '<div class="xp-ed xp-ed--none"><div class="empty">' + icon('sliders') + '<p class="empty__title">Nothing selected</p><button type="button" class="btn btn--secondary empty__act" data-add>' + icon('plus') + 'Add ' + esc(T(pageType).one) + '</button></div></div>';
    return;
  }
  const body = pane.querySelector('.xp-ed__body');
  const y = body ? body.scrollTop : 0;
  const t = e.t, v = e.id ? M.find(t, e.id) : null, inPop = e === pop;
  const title = e.id ? e.orig.name : 'New ' + T(t).one;
  pane.innerHTML =
    '<form class="xp-ed" novalidate>' +
    '<header class="xp-ed__head"><button type="button" class="btn btn--ghost btn--icon xp-ed__back" data-back aria-label="Back to the list">' + icon('left') + '</button>' +
    '<div class="xp-ed__titles"><h2 class="xp-ed__title">' + esc(title) + '</h2>' + (v && v.is_default ? '<div class="xp-ed__ids"><span class="xm xm--own">Default</span></div>' : '') + '</div>' +
    (v && !inPop ? '<div class="xp-ed__acts"><button type="button" class="btn btn--ghost btn--row" data-dup>' + icon('copy') + '<span>Duplicate</span></button>' +
      (v.is_default ? '' : '<button type="button" class="btn btn--danger btn--row" data-del>' + icon('trash') + '<span>Delete</span></button>') + '</div>' : '') +
    '</header>' +
    '<div class="xp-ed__body">' +
    (hasSample(t) ? '<section class="xp-ed__top" aria-label="Sample" data-sample></section>' : '') +
    '<div class="xe-name">' + field('xe-name', 'Name', '<input class="input" id="xe-name" name="name" autocomplete="off" maxlength="40" value="' + esc(e.draft.name) + '">', 'name', e) + '</div>' +
    valueFields(e) +
    '</div>' +
    '<footer class="xp-ed__foot"><span class="xp-ed__state" data-state></span>' +
    (inPop && v ? '<button type="button" class="btn btn--secondary" data-savecopy>Save as a copy</button>' : '') +
    '<button type="button" class="btn btn--secondary" data-cancel>' + (inPop ? 'Cancel' : 'Discard') + '</button>' +
    '<button type="submit" class="btn btn--primary" data-save>' + (v ? 'Save' : 'Add ' + esc(T(t).one)) + '</button></footer>' +
    '</form>';
  const form = pane.querySelector('form');
  bind(form, e);
  drawSample(e);
  syncState(e);
  const nb = pane.querySelector('.xp-ed__body');
  if (nb) nb.scrollTop = y;
  if (t === 'font') drawFamilies(e, form, true);
  if (e === ed) fitPane();
}

/* the editor never runs past the bottom of the window, so Save stays in reach */
function fitPane() {
  const pane = root.querySelector('#xp-pane'), box = pane && pane.querySelector('.xp-ed');
  if (!box) return;
  if (narrow()) { box.style.maxHeight = ''; return; }
  const head = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 52;
  const top = Math.max(pane.getBoundingClientRect().top, head + 12);
  box.style.maxHeight = Math.max(320, window.innerHeight - top - 12) + 'px';
}

function field(id, label, control, key, e, cls) {
  const err = e.errors[key];
  return '<div class="field xe-f' + (cls ? ' ' + cls : '') + '" data-f="' + esc(key) + '"><span class="label"><label for="' + id + '">' + esc(label) + '</label></span>' + control +
    '<p class="field__error"' + (err ? '' : ' hidden') + '>' + icon('alert') + '<span>' + esc(err || '') + '</span></p></div>';
}
const errLine = (e, key, cls) => '<p class="field__error' + (cls ? ' ' + cls : '') + '"' + (e.errors[key] ? '' : ' hidden') + ' data-err="' + esc(key) + '">' + icon('alert') + '<span>' + esc(e.errors[key] || '') + '</span></p>';
const unit = (id, val, u, attrs) => '<div class="affix xp-unit"><input class="input num" id="' + id + '" inputmode="numeric" autocomplete="off" value="' + esc(val) + '"' + (attrs || '') + '><span class="affix__part">' + u + '</span></div>';

function drawSample(e) {
  const box = paneOf(e).querySelector('[data-sample]');
  if (box) box.innerHTML = editorSample(e.t, { id: e.id, name: e.draft.name, settings: e.draft.settings });
}
function syncState(e) {
  const p = paneOf(e);
  const s = p.querySelector('[data-state]'), b = p.querySelector('[data-save]');
  const d = dirtyOf(e);
  if (s) s.textContent = e.id === null ? '' : d ? 'Unsaved changes' : '';
  if (b) b.disabled = e.id !== null && !d;
}
function touched(e) { syncState(e); }

/* ------------------------------------------------------------------ fields per type */
function valueFields(e) {
  const t = e.t, s = e.draft.settings;
  if (M.isPx(t)) return '<div class="xe-row">' + field('xe-px', t === 'breakpoint' ? 'Width' : t === 'font_size' ? 'Size' : 'Value', unit('xe-px', s.px, 'px', ' data-px'), 'px', e) + '</div>';
  if (t === 'color') {
    return '<div class="xe-row">' + field('xe-hex', 'Color', '<div class="xp-color"><label class="xp-color__pick"><span class="sr-only">Pick a color</span><input type="color" id="xe-pick" value="' + esc(String(s.hex).toLowerCase()) + '"><span class="xs-sw"><span data-chip style="background:' + esc(colorCss(s)) + '"></span></span></label>' +
      '<input class="input mono" id="xe-hex" autocomplete="off" spellcheck="false" value="' + esc(s.hex) + '"></div>', 'hex', e) +
      field('xe-a', 'Opacity', '<div class="xp-range"><input type="range" id="xe-a-r" min="0" max="100" value="' + esc(s.opacity) + '" aria-label="Opacity"><div class="affix xp-unit xp-unit--s"><input class="input num" id="xe-a" inputmode="numeric" value="' + esc(s.opacity) + '"><span class="affix__part">%</span></div></div>', 'opacity', e) + '</div>';
  }
  if (t === 'font') {
    const meta = fontMeta(s) || { weights: [400], italic: false };
    return field('xe-src', 'Type', '<div class="seg xp-seg" role="radiogroup" id="xe-src">' + [['google', 'Google'], ['system', 'System']].map(([k, l]) => '<button type="button" class="seg__opt" role="radio" data-src="' + k + '" aria-checked="' + (s.source === k) + '">' + l + '</button>').join('') + '</div>', 'source', e) +
      field('xe-fq', 'Family', '<div class="xp-fam"><div class="xp-fam__search">' + icon('search') + '<input class="input" id="xe-fq" type="search" autocomplete="off" placeholder="' + (s.source === 'google' ? fonts().google.length + ' Google fonts' : 'System fonts') + '" aria-controls="xe-fl"></div><ul class="xp-fam__list" id="xe-fl" role="listbox" aria-label="Family" tabindex="-1"></ul></div>', 'family', e) +
      field('xe-w', 'Variant', '<select class="select" id="xe-w">' + variantOpts(meta, s) + '</select>', 'weight', e, 'xe-narrow');
  }
  if (t === 'color_scheme') {
    return '<div class="field" data-f="roles"><span class="label">Colors</span><ul class="xp-roles">' + Object.entries(M.roles()).map(([k, l]) => {
      const c = M.pick('color', s[k]);
      return '<li class="xp-role"><span class="xp-role__label" id="xe-r-' + k + '">' + esc(l) + '</span><button type="button" class="xp-role__btn" data-role="' + k + '" aria-labelledby="xe-r-' + k + ' xe-rv-' + k + '" aria-haspopup="menu">' +
        lead('color', c) + '<span class="xp-role__val" id="xe-rv-' + k + '">' + esc(c ? c.name : 'Pick a color') + '</span>' + icon('down') + '</button>' + errLine(e, k, 'xp-role__err') + '</li>';
    }).join('') + '</ul></div>';
  }
  if (t === 'items_per_row') return itemsFields(e);
  if (M.isStyle(t)) return styleFields(e);
  return '';
}

function variantOpts(m, s) {
  const curV = +s.weight + (s.style === 'italic' ? 'i' : '');
  return m.weights.map((w) => [[w + '', weightName(w)]].concat(m.italic ? [[w + 'i', w === 400 ? 'Italic' : weightName(w) + ' italic']] : [])).flat()
    .map(([k, l]) => '<option value="' + k + '"' + (k === curV ? ' selected' : '') + '>' + esc(l) + '</option>').join('');
}

/* a picker button for a reference field */
function refButton(e, key, kind, value, label, opts) {
  opts = opts || {};
  const id = 'xe-ref-' + key.replace(/[^a-z0-9]/gi, '-');
  let leadHtml, text, item = null;
  if (value === M.INHERIT || value == null || M.isRole(value)) {
    const r = M.isRole(value) ? { role: value.slice(7) } : (opts.inherited || { item: M.def(kind) });
    leadHtml = r.role ? roleLead(r.role) : lead(kind, r.item);
    const what = r.role ? 'from the scheme: ' + (M.roles()[r.role] || r.role) : nameOf(kind, r.item);
    text = M.isRole(value) ? 'From the scheme: ' + (M.roles()[r.role] || r.role) : 'Inherit (' + what + ')';
  } else {
    item = M.pick(kind, value);
    leadHtml = lead(kind, item);
    text = item ? item.name : 'Pick one';
  }
  const canEdit = !pop && item && !opts.noEdit;
  return '<div class="field xs-f' + (opts.wide ? ' xs-f--wide' : '') + '" data-f="' + esc(key) + '">' + (label ? '<span class="label" id="' + id + '-l">' + esc(label) + '</span>' : '') +
    '<div class="xp-refrow"><button type="button" class="xp-ref' + (item ? '' : ' is-inherit') + '" id="' + id + '" data-ref="' + esc(key) + '" data-kind="' + kind + '" aria-labelledby="' + (label ? id + '-l ' : '') + id + '-v" aria-haspopup="menu">' +
    '<span class="xp-ref__lead">' + leadHtml + '</span><span class="xp-ref__val" id="' + id + '-v">' + esc(text) + '</span>' + icon('down') + '</button>' +
    (canEdit ? '<button type="button" class="btn btn--secondary btn--icon xp-ref__edit" data-popedit="' + esc(key) + '" data-kind="' + kind + '" data-id="' + item.id + '" aria-label="Edit ' + esc(item.name) + '">' + icon('pencil') + '</button>' : '') +
    '</div>' + errLine(e, key) + '</div>';
}
function nameOf(kind, item) {
  if (!item) return 'Default';
  return item.name + (M.isPx(kind) ? ', ' + item.settings.px + 'px' : '');
}

/* items per row */
function itemsFields(e) {
  const s = e.draft.settings;
  const bps = M.list('breakpoint');
  const bpOpts = (curV, edge) => (edge === 'start' ? '<option value="start"' + (curV === 'start' ? ' selected' : '') + '>Start (0 px)</option>' : '') +
    bps.map((b) => '<option value="' + b.id + '"' + (b.id === +curV ? ' selected' : '') + '>' + esc(b.name) + ' ' + b.settings.px + '</option>').join('') +
    (edge === 'end' ? '<option value="end"' + (curV === 'end' ? ' selected' : '') + '>Any width</option>' : '');
  const step = (path, n, label) => '<div class="xp-step"><button type="button" class="btn btn--secondary btn--row btn--icon" data-step="-1" data-path="' + path + '" aria-label="Fewer">' + icon('minus') + '</button>' +
    '<input class="input num" data-n="' + path + '" inputmode="numeric" value="' + esc(n) + '" aria-label="' + esc(label) + '"><button type="button" class="btn btn--secondary btn--row btn--icon" data-step="1" data-path="' + path + '" aria-label="More">' + icon('plus') + '</button></div>';
  const range = (k) => {
    const sc = B.screens;
    if (k === 'desktop') return (sc.laptop.max + 1) + ' and up';
    if (k === 'phone') return 'up to ' + sc.phone.max;
    const below = { laptop: 'tablet', tablet: 'phone' }[k];
    return (sc[below].max + 1) + ' to ' + sc[k].max;
  };
  const inh = { item: M.def('spacing') };
  return '<div class="field" data-f="sizes"><span class="label">Screen sizes</span><div class="xp-sizes">' +
    SCREENS.map(([k, l, ic]) => '<div class="xp-size" data-sz="' + k + '"><span class="xp-size__name">' + icon(ic) + '<span><b>' + l + '</b><small>' + range(k) + ' px</small></span></span>' +
      step('sizes.' + k, s.sizes[k].items, l + ' items') + '<span class="xp-size__x">items</span>' +
      '<div class="xp-size__sp">' + refButton(e, 'sizes.' + k + '.spacing', 'spacing', s.sizes[k].spacing, null, { inherited: inh, noEdit: true }) + '</div></div>').join('') +
    '</div>' + errLine(e, 'sizes') + '</div>' +
    '<div class="field" data-f="rules"><span class="label">Extra rules</span>' +
    (s.rules.length ? '<ol class="xp-rules">' + s.rules.map((r, i) => '<li class="xp-rule' + (e.errors['rules.' + i] ? ' is-bad' : '') + '" data-rule="' + i + '"><span class="xp-rule__n">' + (i + 1) + '</span><span class="xp-rule__range">' +
      '<label class="xp-rule__part"><span>From</span><select class="select" data-rf="from" data-i="' + i + '">' + bpOpts(r.from, 'start') + '</select></label>' +
      '<label class="xp-rule__part"><span>up to</span><select class="select" data-rf="to" data-i="' + i + '">' + bpOpts(r.to, 'end') + '</select></label></span>' +
      '<span class="xp-rule__amount"><span class="xp-rule__part">' + step('rules.' + i, r.items, 'Rule ' + (i + 1) + ' items') + '<span>items</span></span>' +
      '<span class="xp-rule__sp">' + refButton(e, 'rules.' + i + '.spacing', 'spacing', r.spacing, null, { inherited: inh, noEdit: true }) + '</span></span>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon xp-rule__rm" data-rm="' + i + '" aria-label="Remove rule ' + (i + 1) + '">' + icon('x') + '</button>' +
      errLine(e, 'rules.' + i, 'xp-rule__err') + '</li>').join('') + '</ol>' : '') +
    (s.rules.length < 12 ? '<button type="button" class="btn btn--secondary btn--row xp-rules__add" data-addrule>' + icon('plus') + '<span>Add rule</span></button>' : '') + '</div>';
}

/* styles */
function styleFields(e) {
  const t = e.t, s = e.draft.settings;
  return M.groups(t).map((g) => {
    const vis = g.fields.filter((f) => M.shown(f, s));
    if (!vis.length) return '';
    const toggles = vis.filter((f) => f.kind === 'toggle'), rest = vis.filter((f) => f.kind !== 'toggle');
    const grid = rest.length ? '<div class="xs-grid">' + rest.map((f) => styleField(e, f)).join('') + '</div>' : '';
    const tg = toggles.length ? '<div class="xs-toggles">' + toggles.map((f) => styleField(e, f)).join('') + '</div>' : '';
    return '<section class="xs-group"><h3 class="xp-ed__h">' + esc(g.title) + '</h3>' + (g.fields[0].kind === 'toggle' ? tg + grid : grid + tg) + '</section>';
  }).join('');
}
function styleField(e, f) {
  const s = e.draft.settings, val = s[f.key], id = 'xe-s-' + f.key;
  if (M.isRef(f.kind)) return refButton(e, f.key, f.kind, val, f.label, { inherited: M.inherited(e.t, f, e.id), wide: f.kind === 'button' || f.kind === 'title' });
  if (f.kind === 'choice') {
    return '<div class="field xs-f' + (f.wide ? ' xs-f--wide' : '') + '" data-f="' + f.key + '"><span class="label" id="' + id + '-l">' + esc(f.label) + '</span><div class="seg xp-seg xs-seg" role="radiogroup" aria-labelledby="' + id + '-l">' +
      f.options.map(([k, l]) => '<button type="button" class="seg__opt" role="radio" data-choice="' + f.key + '" data-v="' + esc(k) + '" aria-checked="' + (String(val) === String(k)) + '">' + esc(l) + '</button>').join('') + '</div>' + errLine(e, f.key) + '</div>';
  }
  if (f.kind === 'toggle') return '<label class="switch xs-switch"><input type="checkbox" role="switch" data-toggle="' + f.key + '"' + (val ? ' checked' : '') + '><span class="switch__track" aria-hidden="true"></span><span>' + esc(f.label) + '</span></label>';
  if (f.kind === 'text') return field(id, f.label, '<input class="input" id="' + id + '" data-text="' + f.key + '" maxlength="' + (f.max || 40) + '" autocomplete="off" value="' + esc(val) + '">', f.key, e, 'xs-f');
  if (f.kind === 'number') return field(id, f.label, unit(id, val, f.unit || '', ' data-num="' + f.key + '"'), f.key, e, 'xs-f');
  if (f.kind === 'blocks') {
    const names = Object.fromEntries(f.options);
    return '<ol class="xs-blocks xs-f--wide" aria-label="' + esc(f.label) + '">' + val.map((b, i) => '<li class="xs-block' + (b.on ? '' : ' is-off') + '"><label class="xs-block__on"><input type="checkbox" class="check" data-block="' + i + '"' + (b.on ? ' checked' : '') + '><span>' + esc(names[b.key] || b.key) + '</span></label>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-move="' + i + '" data-dir="-1" aria-label="Move ' + esc(names[b.key]) + ' up"' + (i === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-move="' + i + '" data-dir="1" aria-label="Move ' + esc(names[b.key]) + ' down"' + (i === val.length - 1 ? ' disabled' : '') + '>' + icon('down') + '</button></li>').join('') + '</ol>' + errLine(e, f.key);
  }
  return '';
}

/* ------------------------------------------------------------------ editor events */
const getPath = (o, path) => path.split('.').reduce((x, k) => (x == null ? x : x[k]), o);
function setPath(o, path, v) { const ks = path.split('.'); const last = ks.pop(); ks.reduce((x, k) => x[k], o)[last] = v; }

function bind(form, e) {
  const rerender = (focusSel) => {
    renderPane(e);
    if (focusSel) { const f = paneOf(e).querySelector(focusSel); if (f) f.focus({ preventScroll: true }); }
  };
  const changed = (redraw) => { if (redraw) drawSample(e); touched(e); };
  form.addEventListener('submit', (ev) => { ev.preventDefault(); save(e); });
  form.querySelector('#xe-name').addEventListener('input', (ev) => { e.draft.name = ev.target.value; changed(e.t === 'breakpoint'); });

  form.addEventListener('click', async (ev) => {
    const tgt = ev.target;
    if (tgt.closest('[data-back]')) { back(); return; }
    if (tgt.closest('[data-cancel]')) { cancel(e); return; }
    if (tgt.closest('[data-savecopy]')) { saveCopy(); return; }
    if (tgt.closest('[data-dup]')) { duplicate(e.t, e.id); return; }
    if (tgt.closest('[data-del]')) { del(e.t, e.id); return; }
    const src = tgt.closest('[data-src]');
    if (src) {
      const s = e.draft.settings;
      if (s.source === src.dataset.src) return;
      s.source = src.dataset.src;
      s.family = s.source === 'system' ? fonts().system[0].family : 'Inter';
      s.weight = 400; s.style = 'normal';
      rerender('[data-src="' + s.source + '"]'); changed(true);
      return;
    }
    const role = tgt.closest('[data-role]');
    if (role) { rolePick(e, role); return; }
    const ref = tgt.closest('[data-ref]');
    if (ref) { refPick(e, ref); return; }
    const pe = tgt.closest('[data-popedit]');
    if (pe) { openPopup(pe.dataset.kind, +pe.dataset.id, pe.dataset.popedit); return; }
    const st = tgt.closest('[data-step]');
    if (st) {
      const p = st.dataset.path + '.items', n = Math.max(1, Math.min(12, (+getPath(e.draft.settings, p) || 0) + +st.dataset.step));
      setPath(e.draft.settings, p, n);
      st.parentElement.querySelector('[data-n]').value = n;
      changed(true);
      return;
    }
    if (tgt.closest('[data-addrule]')) {
      const bps = M.list('breakpoint');
      e.draft.settings.rules.push({ from: bps[0] ? bps[0].id : 'start', to: 'end', items: 2, spacing: M.INHERIT });
      rerender('[data-rule="' + (e.draft.settings.rules.length - 1) + '"] select'); changed(true);
      return;
    }
    const rm = tgt.closest('[data-rm]');
    if (rm) { e.draft.settings.rules.splice(+rm.dataset.rm, 1); rerender('[data-addrule]'); changed(true); return; }
    const c = tgt.closest('[data-choice]');
    if (c) { e.draft.settings[c.dataset.choice] = c.dataset.v; rerender('[data-choice="' + c.dataset.choice + '"][data-v="' + CSS.escape(c.dataset.v) + '"]'); changed(true); return; }
    const mv = tgt.closest('[data-move]');
    if (mv) {
      const f = M.fields(e.t).find((x) => x.kind === 'blocks');
      const list = e.draft.settings[f.key], i = +mv.dataset.move, j = i + +mv.dataset.dir;
      if (j < 0 || j >= list.length) return;
      [list[i], list[j]] = [list[j], list[i]];
      rerender('[data-move="' + j + '"][data-dir="' + mv.dataset.dir + '"]'); changed(true);
    }
  });

  form.addEventListener('input', (ev) => {
    const x = ev.target;
    if (x.matches('[data-px]')) { e.draft.settings.px = x.value.trim() === '' ? '' : (Number.isFinite(+x.value) ? +x.value : x.value); changed(true); return; }
    if (x.matches('[data-n]')) { setPath(e.draft.settings, x.dataset.n + '.items', +x.value || x.value); changed(true); return; }
    if (x.matches('[data-text]')) { e.draft.settings[x.dataset.text] = x.value; changed(true); return; }
    if (x.matches('[data-num]')) { e.draft.settings[x.dataset.num] = x.value.trim() === '' ? '' : +x.value; changed(true); return; }
    if (x.id === 'xe-pick') {
      e.draft.settings.hex = x.value.toUpperCase(); e.bad = false;
      if (+e.draft.settings.opacity === 0) e.draft.settings.opacity = 100;
      syncColor(form, e, 'pick'); changed(true); return;
    }
    if (x.id === 'xe-hex') {
      const c = parseColor(x.value);
      e.bad = !c;
      if (c) { e.draft.settings.hex = c.hex; e.draft.settings.opacity = c.opacity; syncColor(form, e, 'hex'); }
      showError(e, 'hex', c ? null : 'Enter a color like #1F6FEB or rgba(31, 111, 235, 0.5)');
      changed(true); return;
    }
    if (x.id === 'xe-a' || x.id === 'xe-a-r') {
      const n = Number(x.value);
      const ok = x.value.trim() !== '' && Number.isFinite(n) && n >= 0 && n <= 100;
      showError(e, 'opacity', ok ? null : 'Enter 0 to 100');
      if (ok) { e.draft.settings.opacity = Math.round(n); syncColor(form, e, x.id); }
      changed(true); return;
    }
    if (x.id === 'xe-fq') drawFamilies(e, form);
  });

  form.addEventListener('change', (ev) => {
    const x = ev.target;
    if (x.id === 'xe-w') { e.draft.settings.weight = parseInt(x.value, 10); e.draft.settings.style = /i$/.test(x.value) ? 'italic' : 'normal'; changed(true); return; }
    if (x.matches('[data-rf]')) { const r = e.draft.settings.rules[+x.dataset.i]; r[x.dataset.rf] = /^\d+$/.test(x.value) ? +x.value : x.value; changed(true); return; }
    if (x.matches('[data-toggle]')) { e.draft.settings[x.dataset.toggle] = x.checked; rerender('[data-toggle="' + x.dataset.toggle + '"]'); changed(true); return; }
    if (x.matches('[data-block]')) {
      const f = M.fields(e.t).find((y) => y.kind === 'blocks');
      e.draft.settings[f.key][+x.dataset.block].on = x.checked;
      x.closest('.xs-block').classList.toggle('is-off', !x.checked);
      changed(true);
    }
  });

  if (e.t === 'font') {
    const list = form.querySelector('#xe-fl'), q = form.querySelector('#xe-fq');
    const choose = (fam) => {
      const s = e.draft.settings;
      s.family = fam;
      const m = fontMeta(s);
      if (m && !m.weights.includes(+s.weight)) s.weight = m.weights.reduce((a, b) => (Math.abs(b - 400) < Math.abs(a - 400) ? b : a));
      if (m && !m.italic) s.style = 'normal';
      form.querySelector('#xe-w').innerHTML = variantOpts(m || { weights: [400], italic: false }, s);
      showError(e, 'family', null);
      drawFamilies(e, form);
      changed(true);
    };
    list.addEventListener('click', (ev) => { const o = ev.target.closest('.xp-fam__opt'); if (o) choose(o.dataset.fam); });
    list.addEventListener('keydown', (ev) => {
      const o = ev.target.closest('.xp-fam__opt'); if (!o) return;
      if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); const n = ev.key === 'ArrowDown' ? o.nextElementSibling : o.previousElementSibling; if (n) n.focus(); else if (ev.key === 'ArrowUp') q.focus(); }
      if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); choose(o.dataset.fam); const again = list.querySelector('[data-fam="' + CSS.escape(o.dataset.fam) + '"]'); if (again) again.focus(); }
    });
    q.addEventListener('keydown', (ev) => {
      if (ev.key === 'ArrowDown') { ev.preventDefault(); const f = list.querySelector('.xp-fam__opt'); if (f) f.focus(); }
      if (ev.key === 'Enter') { ev.preventDefault(); const f = list.querySelector('.xp-fam__opt'); if (f) choose(f.dataset.fam); }
    });
  }
}

function syncColor(form, e, from) {
  const s = e.draft.settings;
  form.querySelector('[data-chip]').style.background = colorCss(s);
  if (from !== 'pick') form.querySelector('#xe-pick').value = s.hex.toLowerCase();
  if (from !== 'hex') form.querySelector('#xe-hex').value = s.opacity >= 100 ? s.hex : colorCss(s);
  if (from !== 'xe-a') form.querySelector('#xe-a').value = s.opacity;
  if (from !== 'xe-a-r') form.querySelector('#xe-a-r').value = s.opacity;
}

function drawFamilies(e, form, center) {
  const list = form.querySelector('#xe-fl'), q = form.querySelector('#xe-fq');
  if (!list) return;
  const s = e.draft.settings;
  const src = s.source === 'system' ? fonts().system : fonts().google;
  const term = q.value.trim().toLowerCase();
  const items = src.filter((f) => !term || f.family.toLowerCase().includes(term) || f.category.toLowerCase() === term);
  list.innerHTML = items.length ? items.map((f) => '<li role="option" class="xp-fam__opt" tabindex="-1" data-fam="' + esc(f.family) + '" aria-selected="' + (f.family === s.family) + '"><span>' + esc(f.family) + '</span><small>' + esc(f.category) + '</small>' + icon('check') + '</li>').join('')
    : '<li class="xp-fam__none">No fonts match "' + esc(q.value.trim()) + '"</li>';
  if (center) { const c = list.querySelector('[aria-selected="true"]'); if (c) list.scrollTop = c.offsetTop - list.clientHeight / 2 + c.offsetHeight / 2; }
}

function showError(e, key, msg) {
  if (msg) e.errors[key] = msg; else delete e.errors[key];
  const p = paneOf(e).querySelector('[data-f="' + CSS.escape(key) + '"] > .field__error, [data-err="' + CSS.escape(key) + '"]');
  if (p) { p.hidden = !msg; p.querySelector('span').textContent = msg || ''; }
}

/* ------------------------------------------------------------------ pickers */
function refPick(e, btn) {
  const key = btn.dataset.ref, kind = btn.dataset.kind;
  const value = getPath(e.draft.settings, key);
  const f = M.isStyle(e.t) ? M.fields(e.t).find((x) => x.key === key) : null;
  const inh = f ? M.inherited(e.t, f, e.id) : { item: M.def(kind) };
  const set = (v) => { setPath(e.draft.settings, key, v); renderPane(e); const b = paneOf(e).querySelector('[data-ref="' + CSS.escape(key) + '"]'); if (b) b.focus(); touched(e); };
  const items = [{ label: 'Inherit', meta: inh.role ? 'From the scheme: ' + M.roles()[inh.role] : nameOf(kind, inh.item), on: value === M.INHERIT || value == null, run: () => set(M.INHERIT) }];
  if (kind === 'color' && f) {
    Object.entries(M.roles()).forEach(([k, l]) => items.push({ label: 'From the scheme: ' + l, lead: roleLead(k), on: value === 'scheme:' + k, run: () => set('scheme:' + k) }));
  }
  items.push('sep');
  M.list(kind).forEach((v) => items.push({ label: v.name, meta: valueText(kind, v), lead: lead(kind, v), on: +value === v.id, run: () => set(v.id) }));
  if (!pop) items.push('sep', { label: 'New ' + T(kind).one, icon: 'plus', run: () => openPopup(kind, null, key) });
  menu(btn, items);
}

function rolePick(e, btn) {
  const k = btn.dataset.role;
  const set = (id) => { e.draft.settings[k] = id; showError(e, k, null); renderPane(e); const b = paneOf(e).querySelector('[data-role="' + k + '"]'); if (b) b.focus(); touched(e); };
  const items = M.list('color').map((c) => ({ label: c.name, meta: valueText('color', c), lead: lead('color', c), on: +e.draft.settings[k] === c.id, run: () => set(c.id) }));
  if (!pop) items.push('sep', { label: 'New color', icon: 'plus', run: () => openPopup('color', null, k) });
  menu(btn, items);
}

/* a popover menu; items may carry a leading sample */
function closeMenus() { document.querySelectorAll('.xj-pop').forEach((m) => (m._close ? m._close() : m.remove())); }
function menu(btn, items) {
  closeMenus();
  const m = h('<div class="menu xj-pop xp-pick" role="menu"></div>');
  items.forEach((it) => {
    if (it === 'sep') { if (m.lastElementChild && !m.lastElementChild.matches('hr')) m.appendChild(h('<hr class="menu__sep">')); return; }
    const b = h('<button type="button" role="menuitem" class="menu__item' + (it.bad ? ' menu__item--bad' : '') + '"' + (it.on ? ' aria-current="true"' : '') + '>' +
      (it.lead ? '<span class="xp-pick__lead">' + it.lead + '</span>' : it.icon ? icon(it.icon) : '') + '<span class="xp-pick__label">' + esc(it.label) + '</span>' +
      (it.meta ? '<span class="xp-pick__meta">' + esc(it.meta) + '</span>' : '') + (it.on ? icon('check', 'xp-pick__on') : '') + '</button>');
    b.addEventListener('click', () => { closeMenus(); it.run(); });
    m.appendChild(b);
  });
  if (m.lastElementChild && m.lastElementChild.matches('hr')) m.lastElementChild.remove();
  document.body.appendChild(m);
  const r = btn.getBoundingClientRect(), w = m.offsetWidth, ht = m.offsetHeight;
  m.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px';
  let top = r.bottom + 4; if (top + ht > window.innerHeight - 8) top = Math.max(8, r.top - ht - 4);
  m.style.top = top + 'px';
  setTimeout(() => {
    const off = (ev) => { if (!m.contains(ev.target) && ev.target !== btn) close(); };
    const key = (ev) => { if (ev.key === 'Escape') { ev.stopPropagation(); close(); btn.focus(); } };
    const close = () => { m.remove(); document.removeEventListener('mousedown', off); document.removeEventListener('keydown', key, true); window.removeEventListener('resize', close); };
    m._close = close;
    document.addEventListener('mousedown', off); document.addEventListener('keydown', key, true); window.addEventListener('resize', close);
  });
  const f = m.querySelector('[aria-current]') || m.querySelector('button');
  if (f) f.focus();
  m.addEventListener('keydown', (ev) => {
    if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') return;
    ev.preventDefault();
    const bs = [...m.querySelectorAll('button')], i = bs.indexOf(document.activeElement);
    bs[(i + (ev.key === 'ArrowDown' ? 1 : -1) + bs.length) % bs.length].focus();
  });
}

/* ------------------------------------------------------------------ popup: the same editor in a dialog */
function openPopup(t, id, key) {
  const v = id ? M.find(t, id) : null;
  const draft = v ? { name: v.name, settings: clone(v.settings) } : { name: '', settings: clone(B.starting[t]) };
  if (!v && t === 'color_scheme') Object.keys(draft.settings).forEach((k) => { draft.settings[k] = (M.def('color') || {}).id || null; });
  const el = h('<div class="xp-popwrap"><div class="xp-popbox" role="dialog" aria-modal="true" aria-label="' + esc(v ? v.name : 'New ' + T(t).one) + '"><aside class="xp-pane xp-pane--pop"></aside></div></div>');
  pop = { t, id: v ? v.id : null, draft, orig: clone(draft), errors: {}, bad: false, el, key, back: document.activeElement };
  document.body.appendChild(el);
  document.documentElement.classList.add('is-overlay-open');
  el.addEventListener('mousedown', (ev) => { if (ev.target === el) cancel(pop); });
  el.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !document.querySelector('.xj-pop, .xj-overlay')) { ev.stopPropagation(); cancel(pop); } });
  renderPane(pop);
  const f = el.querySelector('#xe-name');
  if (f) setTimeout(() => f.focus(), 30);
}
function closePopup(pickId) {
  if (!pop) return;
  const p = pop;
  pop = null;
  p.el.remove();
  document.documentElement.classList.remove('is-overlay-open');
  if (pickId != null && ed) {
    if (ed.t === 'color_scheme') ed.draft.settings[p.key] = pickId; else setPath(ed.draft.settings, p.key, pickId);
  }
  if (ed) { renderPane(ed); touched(ed); }
  renderList();
  const again = ed && paneOf(ed).querySelector('[data-ref="' + CSS.escape(p.key) + '"], [data-role="' + CSS.escape(p.key) + '"]');
  if (again) again.focus();
}
async function saveCopy() {
  if (!pop || busy) return;
  const p = pop;
  const name = freeName(p.t, (p.draft.name.trim() || p.orig.name) + ' copy');
  busy = true;
  const r = await api('POST', itemUrl(p.t), { name, settings: p.draft.settings });
  busy = false;
  if (!r.ok) { if (r.status === 422) { p.errors = flatErrors(r.body); renderPane(p); toast('Check the fields marked', 'bad'); } else failed(r); return; }
  M.put(p.t, r.body.data);
  closePopup(r.body.data.id);
  toast('Saved as ' + r.body.data.name + ' for this spot');
}
function freeName(t, name) {
  const taken = (n) => M.list(t).some((x) => x.name.toLowerCase() === n.toLowerCase());
  let base = name.slice(0, 34), tryName = base;
  for (let n = 2; taken(tryName); n++) tryName = base + ' ' + n;
  return tryName;
}

/* ------------------------------------------------------------------ save, discard */
function flatErrors(body) {
  const out = {};
  Object.entries((body && body.errors) || {}).forEach(([k, msgs]) => { out[k.replace(/^settings\./, '')] = [].concat(msgs)[0]; });
  return out;
}
async function save(e) {
  e = e || cur();
  if (!e || busy) return;
  if (e.bad) { toast('Check the fields marked', 'bad'); return; }
  busy = true;
  const btn = paneOf(e).querySelector('[data-save]');
  if (btn) btn.setAttribute('aria-busy', 'true');
  const payload = { name: e.draft.name, settings: e.draft.settings };
  const r = e.id ? await api('PUT', itemUrl(e.t, e.id), payload) : await api('POST', itemUrl(e.t), payload);
  busy = false;
  if (btn) btn.removeAttribute('aria-busy');
  if (!r.ok) {
    if (r.status === 422) { e.errors = flatErrors(r.body); renderPane(e); toast('Check the fields marked', 'bad'); const bad = paneOf(e).querySelector('.field__error:not([hidden])'); if (bad) bad.scrollIntoView({ block: 'center' }); return; }
    failed(r); return;
  }
  const item = r.body.data;
  M.put(e.t, item);
  toast(r.body.message);
  if (e === pop) { closePopup(pop.id === null ? item.id : null); return; }
  e.id = item.id;
  e.draft = { name: item.name, settings: clone(item.settings) };
  e.orig = clone(e.draft);
  e.errors = {};
  history.replaceState(null, '', location.pathname + '?item=' + item.id);
  renderPane(e);
  renderList();
}
async function cancel(e) {
  if (e === pop) { if (await leaveOk(pop)) closePopup(null); return; }
  if (!ed) return;
  if (ed.id === null) {
    if (!(await leaveOk())) return;
    ed = null;
    const first = M.list(pageType)[0];
    if (first && !narrow()) open(pageType, first.id, true); else { closeSheet(); renderPane(); }
    return;
  }
  if (!dirtyOf(ed)) { if (narrow()) closeSheet(); return; }
  if (!(await leaveOk())) return;
  open(ed.t, ed.id, true);
}
async function back() {
  if (!(await leaveOk())) return;
  if (ed && ed.id) open(ed.t, ed.id, true);
  closeSheet();
}

/* below 1180px the editor is a sheet over the list */
function openSheet() { const p = root.querySelector('#xp-pane'); p.classList.add('is-open'); document.documentElement.classList.add('is-overlay-open'); }
function closeSheet() { const p = root.querySelector('#xp-pane'); if (p) p.classList.remove('is-open'); if (!pop) document.documentElement.classList.remove('is-overlay-open'); }
