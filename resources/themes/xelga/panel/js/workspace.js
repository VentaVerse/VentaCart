/* One kind of saved item: a narrow list (search, Add, a row per item with its sample) and the
   editor with the full remaining width (a small sample on top, then the fields; Save and
   Discard always in reach). Every pick of a variable or style is a picker: Inherit first,
   showing what it resolves to, then the saved items, then + New; its edit button opens the
   same editor in a popup, one level deep. Deleting asks once; the Default cannot be deleted,
   and whatever pointed at a deleted item reads its type's Default from then on. */
import { esc, icon, h, clone, same, toast, api, modal, confirmDelete, parseColor, colorCss, fontMeta, fonts, weightName, setFonts } from './util.js';
import * as M from './model.js';
import { area, group, row, bindArea, numberControl } from './field-area.js';
import { rowsArea, rowsClick, bindRows } from './rows.js';
import { menuArea, menuClick, menuInput, menuChange, storeMenuArea } from './menus.js';
import { statusMarks } from './rows.js';
import { sliderArea, sliderClick, bindSlider } from './slider.js';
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
/* the menus core keeps (Store menu, Store footer menu) sit first in the Menus list: shown, never edited */
const storeItems = (t) => (t === 'theme_menu' ? Object.entries(B.store_menus || {}).map(([id, m]) => ({ id, name: m.label, is_default: true, store: true, settings: {} })) : []);
const findAny = (t, id) => storeItems(t).find((x) => x.id === id) || M.find(t, id);
const listAll = (t) => storeItems(t).concat(M.list(t));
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
  const first = (boot.selected && M.find(pageType, boot.selected)) || listAll(pageType)[0];
  if (first && (!narrow() || boot.selected)) open(pageType, first.id, true); else renderPane();
}

/* ------------------------------------------------------------------ list */
function renderList() {
  const t = pageType;
  const q = query.trim().toLowerCase();
  const all = listAll(t);
  const rows = all.filter((v) => !q || v.name.toLowerCase().includes(q) || valueText(t, v).toLowerCase().includes(q));
  let body;
  if (!all.length) body = '<div class="empty"><p class="empty__title">No ' + esc(T(t).label.toLowerCase()) + ' yet</p><button type="button" class="btn btn--secondary empty__act" data-add>' + icon('plus') + '<span>Add ' + esc(T(t).one) + '</span></button></div>';
  else if (!rows.length) body = '<div class="empty"><p class="empty__title">No ' + esc(T(t).label.toLowerCase()) + ' match "' + esc(query.trim()) + '"</p><button type="button" class="btn btn--secondary empty__act" data-clear>Clear search</button></div>';
  else body = '<ul class="xp-rows">' + rows.map((v) => rowHTML(t, v)).join('') + '</ul>';
  root.querySelector('#xp-lists').innerHTML = '<section class="sheet xp-list"><header class="xp-list__head"><h2 class="sheet__title">' + esc(T(t).label) + '</h2></header>' + body + '</section>';
}
function rowHTML(t, v) {
  const on = ed && ed.t === t && ed.id === v.id;
  return '<li class="xp-row' + (on ? ' is-on' : '') + '" data-id="' + v.id + '">' +
    '<button type="button" class="xp-row__main" data-edit' + (on ? ' aria-current="true"' : '') + '>' + (t === 'color' ? '<span class="xp-row__sample">' + rowSample(t, v) + '</span>' : '') +
    '<span class="xp-row__text"><span class="xp-row__line"><span class="xp-row__name">' + esc(v.name) + '</span>' + (v.number ? '<span class="xp-num">#' + v.number + '</span>' : '') + '</span></span></button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xp-row__menu" data-menu aria-label="More for ' + esc(v.name) + '" aria-haspopup="menu">' + icon('dots') + '</button></li>';
}

async function listClick(e) {
  if (e.target.closest('#xp-pane')) return;
  if (e.target.closest('[data-add]')) { if (await leaveOk()) open(pageType, null); return; }
  if (e.target.closest('[data-clear]')) { query = ''; const q = root.querySelector('#xp-q'); q.value = ''; renderList(); q.focus(); return; }
  const row = e.target.closest('.xp-row');
  if (!row) return;
  const id = /^\d+$/.test(row.dataset.id) ? +row.dataset.id : row.dataset.id, v = findAny(pageType, id);
  if (!v) return;
  const menuBtn = e.target.closest('[data-menu]');
  if (menuBtn) {
    menu(menuBtn, [
      { label: 'Edit', icon: 'pencil', run: async () => { if (ed && ed.id === id) { if (narrow()) openSheet(); return; } if (await leaveOk()) open(pageType, id); } },
      ...(v.store ? [] : [{ label: 'Duplicate', icon: 'copy', run: () => duplicate(pageType, id) }]),
      ...(v.is_default ? [] : ['sep', { label: 'Delete', icon: 'trash', bad: true, run: () => del(pageType, id) }]),
    ], 180);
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
  const v = id ? findAny(t, id) : null;
  const draft = v ? { name: v.name, settings: clone(v.settings) } : { name: '', settings: clone(B.starting[t]) };
  if (!v && t === 'color_scheme') Object.keys(draft.settings).forEach((k) => { draft.settings[k] = (M.def('color') || {}).id || null; });
  ed = { t, id: v ? v.id : null, draft, orig: clone(draft), errors: {}, bad: false };
  if (v && !v.store) history.replaceState(null, '', location.pathname + '?item=' + v.id);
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

/* an element of the editor, looking first in its open settings dialog */
function findIn(e, sel) { return document.querySelector('body > .xr-modal ' + sel) || paneOf(e).querySelector(sel); }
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
  const mb = document.querySelector('body > .xr-modal .xp-ed__body'), my = mb ? mb.scrollTop : 0;
  document.querySelectorAll('body > .xr-modal').forEach((x) => x.remove());
  const t = e.t, v = e.id ? findAny(t, e.id) : null, inPop = e === pop;
  if (v && v.store) { renderStoreMenu(pane, e, v); return; }
  const title = e.id ? e.orig.name : 'New ' + T(t).one;
  /* the head carries the name, the Unsaved mark and the actions, so Save stays in view */
  pane.innerHTML =
    '<form class="xp-ed" novalidate>' +
    '<header class="xp-ed__head"><button type="button" class="btn btn--ghost btn--icon xp-ed__back" data-back aria-label="Back to the list">' + icon('left') + '</button>' +
    '<div class="xp-ed__titles"><h2 class="xp-ed__title">' + esc(title) + '</h2>' + (v && v.is_default ? '<span class="xm xm--own">Default</span>' : '') +
    (v && v.number ? '<button type="button" class="xp-num xp-num--copy" data-copynum="' + v.number + '" title="Copy .module-' + v.number + ' for custom CSS" aria-label="Module number ' + v.number + '. Copy .module-' + v.number + '">#' + v.number + '</button>' : '') +
    '<span class="xm xm--unsaved" data-state hidden>Unsaved</span></div>' +
    '<div class="xp-ed__acts">' +
    (v && !inPop ? '<button type="button" class="btn btn--ghost btn--icon" data-dup aria-label="Duplicate ' + esc(v.name) + '">' + icon('copy') + '</button>' +
      (v.is_default ? '' : '<button type="button" class="btn btn--ghost btn--icon xp-ed__del" data-del aria-label="Delete ' + esc(v.name) + '">' + icon('trash') + '</button>') : '') +
    (t === 'footer' ? '<button type="button" class="btn btn--secondary" data-footersettings>' + icon('settings') + '<span>Footer settings</span></button>' : '') +
    (inPop && v ? '<button type="button" class="btn btn--secondary" data-savecopy>Save as a copy</button>' : '') +
    '<button type="button" class="btn btn--secondary" data-cancel>' + (inPop ? 'Cancel' : 'Discard') + '</button>' +
    '<button type="submit" class="btn btn--primary" data-save>' + (v ? 'Save' : 'Add ' + esc(T(t).one)) + '</button></div>' +
    '</header>' +
    '<div class="xp-ed__body">' +
    (hasSample(t) ? '<section class="xp-ed__top" aria-label="Readability" data-sample></section>' : '') +
    area(settingsGroups(e)) +
    '</div>' +
    '</form>';
  const form = pane.querySelector('form');
  bindArea(form);
  bind(form, e);
  if (t === 'footer') bindRows(ctx(e), form);
  if (t === 'slider') bindSlider(ctx(e), form);
  drawSample(e);
  syncState(e);
  const nb = pane.querySelector('.xp-ed__body');
  if (nb) nb.scrollTop = y;
  /* a settings dialog (footer, row, column) sits on the page itself, out of the editor's box */
  const modal = pane.querySelector('.xr-modal');
  if (modal) {
    document.body.appendChild(modal);
    bindArea(modal);
    bind(modal, e);
    if (t === 'footer') bindRows(ctx(e), modal);
    const nmb = modal.querySelector('.xp-ed__body');
    if (nmb) nmb.scrollTop = my;
  }
  if (t === 'font') drawFamilies(e, form, true);
  if (e === ed) fitPane();
}

/* a store menu: its items as core composes them, read only */
function renderStoreMenu(pane, e, v) {
  pane.innerHTML = '<div class="xp-ed"><header class="xp-ed__head"><button type="button" class="btn btn--ghost btn--icon xp-ed__back" data-back aria-label="Back to the list">' + icon('left') + '</button>' +
    '<div class="xp-ed__titles"><h2 class="xp-ed__title">' + esc(v.name) + '</h2><span class="xm xm--own">From the store</span></div></header>' +
    '<div class="xp-ed__body">' + area(storeMenuArea(ctx(e), v.id)) + '</div></div>';
  bindArea(pane);
  pane.querySelector('[data-back]').addEventListener('click', () => closeSheet());
  fitPane();
}

/* the editor never runs past the bottom of the window, so Save stays in reach */
function fitPane() {
  const pane = root.querySelector('#xp-pane'), box = pane && pane.querySelector('.xp-ed');
  if (!box) return;
  if (narrow()) { box.style.maxHeight = ''; return; }
  const head = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--header-h')) || 52;
  const top = Math.max(pane.getBoundingClientRect().top, head + 12);
  box.style.maxHeight = Math.max(320, window.innerHeight - top - 12) + 'px';
  /* the row editor fills the window down to its bottom */
  box.style.minHeight = pageType === 'footer' ? box.style.maxHeight : '';
}

const errOf = (e, key) => e.errors[key] || null;

function drawSample(e) {
  const box = paneOf(e).querySelector('[data-sample]');
  if (box) box.innerHTML = editorSample(e.t, { id: e.id, name: e.draft.name, settings: e.draft.settings });
}
function syncState(e) {
  const p = paneOf(e);
  const s = p.querySelector('[data-state]'), b = p.querySelector('[data-save]');
  const d = dirtyOf(e);
  if (s) s.hidden = e.id === null || !d;
  if (b) b.disabled = e.id !== null && !d;
}
function touched(e) { syncState(e); }

/* ------------------------------------------------------------------ fields per type
   Every page's settings go through the shared settings area (field-area.js): groups of rows. */
function settingsGroups(e) {
  const t = e.t, s = e.draft.settings;
  const name = row('name', 'Name', '<input class="input" id="xe-name" name="name" autocomplete="off" maxlength="40" value="' + esc(e.draft.name) + '">', { for: 'xe-name', error: errOf(e, 'name') });
  if (M.isPx(t)) {
    const label = t === 'breakpoint' ? 'Width' : t === 'font_size' ? 'Size' : 'Value';
    return [name, row('px', label, numberControl('xe-px', s.px, 'px', { min: B.px[t].min, max: B.px[t].max, attrs: ' data-px' }), { for: 'xe-px', error: errOf(e, 'px') })];
  }
  if (t === 'color') {
    return [name,
      row('hex', 'Color', '<div class="xp-color"><label class="xp-color__pick"><span class="sr-only">Pick a color</span><input type="color" id="xe-pick" value="' + esc(String(s.hex).toLowerCase()) + '"><span class="xs-sw"><span data-chip style="background:' + esc(colorCss(s)) + '"></span></span></label>' +
        '<input class="input mono" id="xe-hex" autocomplete="off" spellcheck="false" value="' + esc(s.hex) + '"></div>', { for: 'xe-hex', error: errOf(e, 'hex') }),
      row('opacity', 'Opacity', numberControl('xe-a', s.opacity, '%', { min: 0, max: 100 }), { for: 'xe-a', error: errOf(e, 'opacity') }),
    ];
  }
  if (t === 'font') {
    const meta = fontMeta(s) || { weights: [400], italic: false };
    return [name,
      row('source', 'Type', '<div class="seg xp-seg" role="radiogroup" id="xe-src">' + [['google', 'Google'], ['system', 'System']].map(([k, l]) => '<button type="button" class="seg__opt" role="radio" data-src="' + k + '" aria-checked="' + (s.source === k) + '">' + l + '</button>').join('') + '</div>'),
      row('family', 'Family', '<div class="xp-fam"><div class="xp-fam__search">' + icon('search') + '<input class="input" id="xe-fq" type="search" autocomplete="off" placeholder="' + (s.source === 'google' ? fonts().google.length + ' Google fonts' : 'System fonts') + '" aria-controls="xe-fl"></div><ul class="xp-fam__list" id="xe-fl" role="listbox" aria-label="Family" tabindex="-1"></ul></div>', { for: 'xe-fq', error: errOf(e, 'family') }),
      row('weight', 'Variant', '<select class="select" id="xe-w">' + variantOpts(meta, s) + '</select>', { for: 'xe-w', error: errOf(e, 'weight') }),
    ];
  }
  if (t === 'color_scheme') {
    return [name, group('color_scheme:colors', 'Colors', Object.entries(M.roles()).map(([k, l]) => {
      const c = M.pick('color', s[k]);
      return row(k, l, '<button type="button" class="xp-role__btn" data-role="' + k + '" aria-labelledby="xf-l-' + k + ' xe-rv-' + k + '" aria-haspopup="menu">' +
        lead('color', c) + '<span class="xp-role__val" id="xe-rv-' + k + '">' + esc(c ? c.name : 'Pick a color') + '</span>' + icon('down') + '</button>', { error: errOf(e, k) });
    }))];
  }
  if (t === 'items_per_row') return [name].concat(itemsGroups(e));
  if (t === 'slider') return sliderArea(ctx(e), name);
  if (M.isModule(t)) return [name].concat(styleGroups(e), statusGroups(e));
  if (M.isSchema(t)) return [name].concat(styleGroups(e));
  if (t === 'footer') return [name].concat(rowsArea(ctx(e)));
  if (t === 'theme_menu') return [name].concat(menuArea(ctx(e)));
  return [name];
}

function variantOpts(m, s) {
  const curV = +s.weight + (s.style === 'italic' ? 'i' : '');
  return m.weights.map((w) => [[w + '', weightName(w)]].concat(m.italic ? [[w + 'i', w === 400 ? 'Italic' : weightName(w) + ' italic']] : [])).flat()
    .map(([k, l]) => '<option value="' + k + '"' + (k === curV ? ' selected' : '') + '>' + esc(l) + '</option>').join('');
}

/* a picker for a reference: Inherit (and what it gives), the items, + New; with an edit button */
function refButton(e, key, kind, value, opts) {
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
  return '<div class="xp-refrow"><button type="button" class="xp-ref' + (item ? '' : ' is-inherit') + '" id="' + id + '" data-ref="' + esc(key) + '" data-kind="' + kind + '" aria-labelledby="' + (opts.labelId ? opts.labelId + ' ' : '') + id + '-v" aria-haspopup="menu">' +
    (leadHtml ? '<span class="xp-ref__lead">' + leadHtml + '</span>' : '') + '<span class="xp-ref__val" id="' + id + '-v">' + esc(text) + '</span>' + icon('down') + '</button>' +
    (canEdit ? '<button type="button" class="btn btn--secondary btn--icon xp-ref__edit" data-popedit="' + esc(key) + '" data-kind="' + kind + '" data-id="' + item.id + '" aria-label="Edit ' + esc(item.name) + '">' + icon('pencil') + '</button>' : '') + '</div>';
}
function nameOf(kind, item) {
  if (!item) return 'Default';
  return item.name + (M.isPx(kind) ? ', ' + item.settings.px + 'px' : '');
}
const labelId = (key) => 'xf-l-' + String(key).replace(/[^a-z0-9]/gi, '-');

/* the widths where Laptop, Tablet and Phone end: the Breakpoints of those names, else the usual ones */
function screens() {
  const by = {};
  M.list('breakpoint').forEach((b) => { const n = b.name.trim().toLowerCase(); if (!(n in by)) by[n] = +b.settings.px; });
  const out = {};
  ['laptop', 'tablet', 'phone'].forEach((k) => { out[k] = by[k] != null ? by[k] : B.screens[k].max; });
  return out;
}

/* items per row: a row per screen size, then the extra rules */
function itemsGroups(e) {
  const s = e.draft.settings;
  const bps = M.list('breakpoint');
  const bpOpts = (curV, edge) => (edge === 'start' ? '<option value="start"' + (curV === 'start' ? ' selected' : '') + '>Start (0 px)</option>' : '') +
    bps.map((b) => '<option value="' + b.id + '"' + (b.id === +curV ? ' selected' : '') + '>' + esc(b.name) + ' ' + b.settings.px + '</option>').join('') +
    (edge === 'end' ? '<option value="end"' + (curV === 'end' ? ' selected' : '') + '>Any width</option>' : '');
  const step = (path, n, label) => numberControl('xe-n-' + path.replace(/\./g, '-'), n, 'items', { min: 1, max: 12, label, attrs: ' data-n="' + path + '"' });
  const range = (k) => {
    const sc = screens();
    if (k === 'desktop') return (sc.laptop + 1) + ' px and up';
    if (k === 'phone') return 'up to ' + sc.phone + ' px';
    const below = { laptop: 'tablet', tablet: 'phone' }[k];
    return (sc[below] + 1) + ' to ' + sc[k] + ' px';
  };
  const inh = { item: M.def('spacing') };
  const sizes = SCREENS.map(([k, l]) => row('sizes.' + k, l + ' (' + range(k) + ')', '<div class="xp-amount">' + step('sizes.' + k, s.sizes[k].items, l + ' items') + '<span class="xp-size__x">spacing</span>' +
    refButton(e, 'sizes.' + k + '.spacing', 'spacing', s.sizes[k].spacing, { inherited: inh, noEdit: true, labelId: labelId('sizes.' + k) }) + '</div>'));
  const rules = s.rules.map((r, i) => row('rules.' + i, 'Rule ' + (i + 1), '<div class="xp-rule" data-rule="' + i + '"><span class="xp-rule__range">' +
    '<label class="xp-rule__part"><span>From</span><select class="select" data-rf="from" data-i="' + i + '">' + bpOpts(r.from, 'start') + '</select></label>' +
    '<label class="xp-rule__part"><span>up to</span><select class="select" data-rf="to" data-i="' + i + '">' + bpOpts(r.to, 'end') + '</select></label></span>' +
    '<span class="xp-amount">' + step('rules.' + i, r.items, 'Rule ' + (i + 1) + ' items') + '<span class="xp-size__x">spacing</span>' +
    refButton(e, 'rules.' + i + '.spacing', 'spacing', r.spacing, { inherited: inh, noEdit: true, labelId: labelId('rules.' + i) }) + '</span>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xp-rule__rm" data-rm="' + i + '" aria-label="Remove rule ' + (i + 1) + '">' + icon('x') + '</button></div>', { error: errOf(e, 'rules.' + i) }));
  if (s.rules.length < 12) rules.push(row('addrule', null, '<button type="button" class="btn btn--secondary btn--row xp-rules__add" data-addrule>' + icon('plus') + '<span>Add rule</span></button>'));
  return [
    group('items_per_row:sizes', 'Screen sizes', sizes.concat(e.errors.sizes ? [row('sizes', null, '', { error: e.errors.sizes })] : [])),
    group('items_per_row:rules', 'Extra rules', rules),
  ];
}

/* fields from a schema (styles, headers, the footer's settings, rows, columns, Status): each a row.
   prefix is where the values sit in the item's settings ('' or 'rows.0.settings.'); a schema with
   tabs (Desktop, Mobile) shows the open tab's groups, then the groups both share. */
function schemaGroups(e, schema, values, prefix) {
  const tabs = (B.tabs || {})[schema] || [];
  const tab = tabs.length ? (e.tab || tabs[0][0]) : null;
  const groupsHtml = M.groups(schema).filter((g) => !g.tab || g.tab === tab).map((g) => group((e.t === schema ? '' : schema + ':') + e.t + ':' + (g.tab ? g.tab + ':' : '') + g.title, g.title,
    g.fields.filter((f) => M.shown(f, values)).map((f, i) => styleField(e, f, i === 0 && f.label.toLowerCase() === g.title.toLowerCase(), values, prefix))));
  if (!tabs.length) return groupsHtml;
  const bar = '<div class="seg xp-seg xf-tabs" role="tablist" aria-label="Screen">' + tabs.map(([k, l, ic]) => '<button type="button" class="seg__opt" role="tab" data-tab="' + k + '" aria-selected="' + (k === tab) + '" aria-checked="' + (k === tab) + '">' + icon(ic) + '<span>' + esc(l) + '</span></button>').join('') + '</div>';
  return [bar].concat(groupsHtml);
}
function styleGroups(e) { return schemaGroups(e, e.t, e.draft.settings, ''); }
function statusGroups(e) { return schemaGroups(e, 'status', e.draft.settings.status || {}, 'status.'); }

function styleField(e, f, bare, values, prefix) {
  values = values || e.draft.settings; prefix = prefix || '';
  const path = prefix + f.key, val = values[f.key], id = 'xe-s-' + path.replace(/[^a-z0-9]/gi, '-');
  const err = { error: errOf(e, path), bare, bareLabel: f.label }, lid = labelId(path);
  const seg = (attr) => '<div class="seg xp-seg xs-seg" role="radiogroup" aria-labelledby="' + lid + '">' +
    f.options.map(([k, l]) => '<button type="button" class="seg__opt" role="radio" ' + attr + '="' + esc(path) + '" data-v="' + esc(k) + '" aria-checked="' + (String(val) === String(k)) + '">' + esc(l) + '</button>').join('') + '</div>';
  if (f.kind === 'theme_menu' || f.kind === 'module') {
    return row(path, f.label, '<button type="button" class="xp-ref" data-pickone="' + esc(path) + '" data-kind="' + f.kind + '"' + (f.module_type ? ' data-mtype="' + esc(f.module_type) + '"' : '') + (f.empty != null ? ' data-empty="' + esc(f.empty) + '"' : '') +
      ' aria-labelledby="' + lid + ' ' + id + '-v" aria-haspopup="menu"><span class="xp-ref__val" id="' + id + '-v">' + esc(pickOneName(f, val)) + '</span>' + icon('down') + '</button>', err);
  }
  if (M.isRef(f.kind)) return row(path, f.label, refButton(e, path, f.kind, val, { inherited: M.inherited(e.t, f, e.id), labelId: lid }), err);
  if (f.kind === 'choice') return row(path, f.label, seg('data-choice'), err);
  if (f.kind === 'pictures') {
    return row(path, f.label, '<div class="xs-pics" role="radiogroup" aria-labelledby="' + lid + '">' + f.options.map(([k, l]) => '<button type="button" class="xs-pic" role="radio" data-choice="' + esc(path) + '" data-v="' + esc(k) + '" aria-checked="' + (String(val) === String(k)) + '">' +
      '<span class="xs-pic__art xs-pic__art--' + esc(k) + '" aria-hidden="true"><i></i><i></i><i></i><i></i></span><span>' + esc(l) + '</span></button>').join('') + '</div>', err);
  }
  if (f.kind === 'toggle') return row(path, f.label, '<label class="switch xs-switch"><input type="checkbox" role="switch" id="' + id + '" data-toggle="' + esc(path) + '"' + (val ? ' checked' : '') + '><span class="switch__track" aria-hidden="true"></span><span class="sr-only">' + esc(f.label) + '</span></label>', err);
  if (f.kind === 'text') return row(path, f.label, '<input class="input" id="' + id + '" data-text="' + esc(path) + '" maxlength="' + (f.max || 40) + '" autocomplete="off" value="' + esc(val) + '">', Object.assign({ for: id }, err));
  if (f.kind === 'date') return row(path, f.label, '<input type="date" class="input xf-date" id="' + id + '" data-text="' + esc(path) + '" value="' + esc(val) + '">', Object.assign({ for: id }, err));
  if (f.kind === 'number') return row(path, f.label, numberControl(id, val, f.unit || '', { min: f.min, max: f.max, step: f.step, attrs: ' data-num="' + esc(path) + '"' }), Object.assign({ for: id }, err));
  if (f.kind === 'icon') {
    return row(path, f.label, '<button type="button" class="xp-ref xp-iconref" data-icon="' + esc(path) + '" aria-labelledby="' + lid + ' ' + id + '-v" aria-haspopup="dialog">' +
      (val ? '<span class="xp-ref__lead">' + storeIcon(val) + '</span>' : '') + '<span class="xp-ref__val" id="' + id + '-v">' + esc(val ? iconLabel(val) : 'None') + '</span>' + icon('down') + '</button>', err);
  }
  if (f.kind === 'image') {
    return row(path, f.label, '<div class="xf-image"><button type="button" class="btn btn--secondary" data-image="' + esc(path) + '">' + icon('image') + '<span>' + (val ? 'Change' : 'Choose an image') + '</span></button>' +
      '<span class="xf-image__name">' + esc(val ? val.split('/').pop() : (f.empty || 'None')) + '</span>' + (val ? '<button type="button" class="btn btn--ghost btn--row" data-imageclear="' + esc(path) + '">Remove</button>' : '') + '</div>', err);
  }
  if (f.kind === 'checks' || f.kind === 'customer_groups') {
    const opts = f.kind === 'checks' ? f.options : (B.customer_groups || []).map((g) => [g.id, g.name]);
    if (!opts.length) return row(path, f.label, '<span class="xf-note">No customer groups</span>', err);
    const on = (val || []).map(String);
    return row(path, f.label, '<div class="xf-checks" role="group" aria-labelledby="' + lid + '">' + opts.map(([k, l]) => '<label class="xf-check"><input type="checkbox" class="check" data-checks="' + esc(path) + '" data-num-values="' + (f.kind === 'customer_groups' ? '1' : '') + '" value="' + esc(k) + '"' + (on.includes(String(k)) ? ' checked' : '') + '><span>' + esc(l) + '</span></label>').join('') + '</div>' +
      (f.kind === 'customer_groups' ? '<span class="xf-note">' + (on.length ? '' : 'None ticked: every group') + '</span>' : ''), err);
  }
  if (f.kind === 'list') return row(path, f.label, listControl(e, f, path, val || []), Object.assign({ bare: bare || true }, { bareLabel: f.label }));
  if (f.kind === 'records') return row(path, f.label, recordsControl(e, f, path, val, lid), err);
  if (f.kind === 'textarea' || f.kind === 'richtext') return row(path, f.label, '<textarea class="input xf-area" id="' + id + '" data-text="' + esc(path) + '" rows="' + (f.kind === 'richtext' ? 6 : 3) + '" maxlength="' + (f.max || 400) + '">' + esc(val) + '</textarea>' + (f.kind === 'richtext' ? '<span class="xf-note">Bold, italic, links and lists may be written as HTML.</span>' : ''), Object.assign({ for: id }, err));
  if (f.kind === 'link') return row(path, f.label, '<input class="input" id="' + id + '" data-text="' + esc(path) + '" maxlength="255" autocomplete="off" placeholder="' + (f.absolute ? 'https://example.com' : '/sale or https://example.com') + '" value="' + esc(val) + '">', Object.assign({ for: id }, err));
  if (f.kind === 'select') return row(path, f.label, '<select class="select" id="' + id + '" data-sel="' + esc(path) + '">' + f.options.map(([k, l]) => '<option value="' + esc(k) + '"' + (String(val) === String(k) ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</select>', Object.assign({ for: id }, err));
  if (f.kind === 'datetime') return row(path, f.label, '<input type="datetime-local" class="input xf-date" id="' + id + '" data-text="' + esc(path) + '" value="' + esc(val) + '">', Object.assign({ for: id }, err));
  if (f.kind === 'effect') return effectRows(e, f, path, val || {});
  if (f.kind === 'blocks') {
    const names = Object.fromEntries(f.options);
    return row(path, f.label, '<ol class="xs-blocks" aria-labelledby="' + lid + '">' + val.map((b, i) => '<li class="xs-block' + (b.on ? '' : ' is-off') + '"><label class="xs-block__on"><input type="checkbox" class="check" data-block="' + i + '"' + (b.on ? ' checked' : '') + '><span>' + esc(names[b.key] || b.key) + '</span></label>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-move="' + i + '" data-dir="-1" aria-label="Move ' + esc(names[b.key]) + ' up"' + (i === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-move="' + i + '" data-dir="1" aria-label="Move ' + esc(names[b.key]) + ' down"' + (i === val.length - 1 ? ' disabled' : '') + '>' + icon('down') + '</button></li>').join('') + '</ol>', err);
  }
  return '';
}

/* the schema field a settings path belongs to (a style's, a header's, a footer row's...) */
function fieldAt(e, path) {
  const find = (schema, k) => M.fields(schema).find((x) => x.key === k) || null;
  if (!path.includes('.')) return M.isSchema(e.t) || e.t === 'footer' ? find(e.t, path) : null;
  if (M.isSchema(e.t)) {
    /* walk lists: banners.0.overlay, slides.1.layers.0.color, status.enabled */
    let fields = M.fields(e.t), f = null;
    const segs = path.split('.');
    for (let i = 0; i < segs.length; i++) {
      const k = segs[i];
      if (/^\d+$/.test(k)) continue;
      if (k === 'status') { fields = M.fields('status'); continue; }
      f = fields.find((x) => x.key === k) || null;
      if (!f) return null;
      if (f.kind === 'list') fields = f.fields || [];
    }
    return f;
  }
  let m = path.match(/^rows\.\d+\.columns\.\d+\.(settings|status)\.(\w+)$/);
  if (m) return find(m[1] === 'status' ? 'status' : 'column', m[2]);
  m = path.match(/^rows\.\d+\.(settings|status)\.(\w+)$/);
  if (m) return find(m[1] === 'status' ? 'status' : 'row', m[2]);
  return null;
}

/* VentaCart's media library, through the hook its script sets (window.MediaLibrary); a click
   made before the script has arrived opens it once it has */
function openMedia(options) {
  if (!document.getElementById('media-library-config')) { toast('The media library is not available here.', 'bad'); return; }
  if (window.MediaLibrary) { window.MediaLibrary.open(options); return; }
  document.addEventListener('media:ready', () => window.MediaLibrary && window.MediaLibrary.open(options), { once: true });
}

/* an image from the media library; the setting keeps the library path */
function pickImage(e, btn) {
  const path = btn.dataset.image, cur = getPath(e.draft.settings, path) || '';
  openMedia({
    mode: 'single', kind: 'theme', value: cur ? [cur] : [], opener: btn,
    start: cur.includes('/') ? cur.slice(0, cur.lastIndexOf('/')) : undefined,
    onChoose: (files) => {
      const f = (files || [])[0];
      if (!f || !f.path) return;
      setPath(e.draft.settings, path, f.path);
      renderPane(e); touched(e);
      const b = findIn(e, '[data-image="' + CSS.escape(path) + '"]'); if (b) b.focus();
    },
  });
}

/* what the row editor and the menu editor are handed */
function ctx(e, rerender) {
  return { e, B, M, esc, icon, h, group, row, area, numberControl, schemaGroups, refButton, storeIcon, iconLabel, getPath, setPath, menu, toast,
    rerender: rerender || ((sel) => { renderPane(e); if (sel) { const f = document.querySelector('body > .xr-modal ' + sel) || paneOf(e).querySelector(sel); if (f) f.focus({ preventScroll: true }); } }),
    errOf: (k) => errOf(e, k), pane: () => paneOf(e), changed: () => touched(e),
    /* a placed module opens in the popup; saving it as a copy puts the copy in its place */
    field: (f, values, prefix) => styleField(e, f, false, values, prefix),
    editModule: (type, id) => openPopup(type, id, null, (newId) => { replaceModule(e, id, newId); }),
    newModule: (type, place) => openPopup(type, null, null, (newId) => place(newId)) };
}

function replaceModule(e, from, to) {
  (e.draft.settings.rows || []).forEach((r) => r.columns.forEach((c) => { c.modules = c.modules.map((x) => (x === from ? to : x)); }));
}

/* ---------------------------------------------- repeating lists (banners, slides, messages...) */
function listControl(e, f, path, items) {
  e.open = e.open || new Set();
  const tf = f.title_field ? f.fields.find((x) => x.key === f.title_field) : null;
  const title = (it, i) => {
    let v = tf ? it[f.title_field] : '';
    if (v && tf.options) { const o = tf.options.find((x) => String(x[0]) === String(v)); if (o) v = o[1]; }
    return v ? String(v).replace(/<[^>]*>/g, '').slice(0, 80) : (f.one.charAt(0).toUpperCase() + f.one.slice(1)) + ' ' + (i + 1);
  };
  return '<div class="xl" data-list="' + esc(path) + '">' + items.map((it, i) => {
    const ip = path + '.' + i, open = e.open.has(ip);
    const marks = f.status ? statusMarks(it.status).map(([k, l]) => '<span class="xr-mark xr-mark--' + k + '">' + esc(l) + '</span>').join('') : '';
    const body = open ? '<div class="xl-body">' + f.fields.filter((x) => M.shown(x, it)).map((x) => styleField(e, x, false, it, ip + '.')).join('') +
      (f.status ? schemaGroups(e, 'status', it.status || {}, ip + '.status.').join('') : '') + '</div>' : '';
    return '<div class="xl-item' + (open ? ' is-open' : '') + '"><div class="xl-bar"><button type="button" class="xl-bar__main" data-litoggle="' + esc(ip) + '" aria-expanded="' + open + '">' + icon('down', 'xl-chev') + '<span class="xl-title">' + esc(title(it, i)) + '</span>' + marks + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-limove="' + esc(ip) + '" data-dir="-1" aria-label="Move up"' + (i === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-limove="' + esc(ip) + '" data-dir="1" aria-label="Move down"' + (i === items.length - 1 ? ' disabled' : '') + '>' + icon('down') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-lidup="' + esc(ip) + '" aria-label="Duplicate"' + (items.length >= (f.max || 50) ? ' disabled' : '') + '>' + icon('copy') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-lirm="' + esc(ip) + '" aria-label="Remove">' + icon('trash') + '</button></div>' + body + '</div>';
  }).join('') + (items.length < (f.max || 50) ? '<button type="button" class="btn btn--secondary btn--row xl-add" data-liadd="' + esc(path) + '">' + icon('plus') + '<span>Add ' + esc(f.one) + '</span></button>' : '') + '</div>';
}
function listItemClick(e, t) {
  let x;
  const split = (ip) => { const k = ip.lastIndexOf('.'); return [ip.slice(0, k), +ip.slice(k + 1)]; };
  if ((x = t.closest('[data-liadd]'))) {
    const path = x.dataset.liadd, f = fieldAt(e, path), list = getPath(e.draft.settings, path) || [];
    list.push(M.itemDefaults(f));
    setPath(e.draft.settings, path, list);
    (e.open = e.open || new Set()).add(path + '.' + (list.length - 1));
    return '[data-litoggle="' + path + '.' + (list.length - 1) + '"]';
  }
  if ((x = t.closest('[data-litoggle]'))) { e.open = e.open || new Set(); const ip = x.dataset.litoggle; if (e.open.has(ip)) e.open.delete(ip); else e.open.add(ip); return { sel: '[data-litoggle="' + ip + '"]', quiet: true }; }
  if ((x = t.closest('[data-limove]'))) { const [path, i] = split(x.dataset.limove), list = getPath(e.draft.settings, path), j = i + +x.dataset.dir; if (j < 0 || j >= list.length) return null; [list[i], list[j]] = [list[j], list[i]]; e.open = new Set(); return '[data-limove="' + path + '.' + j + '"][data-dir="' + x.dataset.dir + '"]'; }
  if ((x = t.closest('[data-lidup]'))) { const [path, i] = split(x.dataset.lidup), list = getPath(e.draft.settings, path); list.splice(i + 1, 0, clone(list[i])); e.open = new Set([path + '.' + (i + 1)]); return '[data-litoggle="' + path + '.' + (i + 1) + '"]'; }
  if ((x = t.closest('[data-lirm]'))) { const [path, i] = split(x.dataset.lirm), list = getPath(e.draft.settings, path); list.splice(i, 1); e.open = new Set(); return '[data-liadd="' + path + '"]'; }
  return null;
}

/* ---------------------------------------------- core records (products, categories, brands, blog) */
const recordNames = {};
const recKey = (rec, id) => rec + ':' + id;
function recordsControl(e, f, path, val, lid) {
  const ids = f.multiple ? (val || []) : (val ? [val] : []);
  const missing = ids.filter((id) => !(recKey(f.record, id) in recordNames));
  if (missing.length) loadRecordNames(f.record, missing).then(() => renderPane(e));
  const name = (id) => recordNames[recKey(f.record, id)] || '…';
  const chips = ids.map((id) => '<span class="xf-chip"><span>' + esc(name(id)) + '</span><button type="button" class="xf-chip__x" data-recrm="' + esc(path) + '" data-id="' + id + '" aria-label="Remove ' + esc(name(id)) + '">' + icon('x') + '</button></span>').join('');
  const canAdd = f.multiple ? ids.length < (f.max || 48) : !ids.length;
  return '<div class="xf-records" role="group" aria-labelledby="' + lid + '">' + chips +
    (canAdd ? '<button type="button" class="btn btn--secondary btn--row" data-recpick="' + esc(path) + '" data-record="' + esc(f.record) + '" data-multiple="' + (f.multiple ? 1 : 0) + '">' + icon(f.multiple ? 'plus' : 'search') + '<span>' + (f.multiple ? 'Add' : 'Pick') + '</span></button>' : '') + '</div>';
}
async function loadRecordNames(rec, ids) {
  ids.forEach((id) => { recordNames[recKey(rec, id)] = recordNames[recKey(rec, id)] || '…'; });
  const r = await api('GET', B.pick_url.replace('__kind__', rec) + '?ids=' + ids.join(','));
  ((r.body && r.body.data && r.body.data.results) || []).forEach((x) => { recordNames[recKey(rec, x.id)] = x.name; });
  ids.forEach((id) => { if (recordNames[recKey(rec, id)] === '…') recordNames[recKey(rec, id)] = 'No longer exists'; });
}
function recordPick(e, btn) {
  closeMenus();
  const path = btn.dataset.recpick, rec = btn.dataset.record, multiple = btn.dataset.multiple === '1';
  const m = h('<div class="menu xj-pop xp-icons xp-recs" role="dialog" aria-label="Pick"><div class="xp-icons__search">' + icon('search') + '<input class="input" type="search" placeholder="Search" aria-label="Search"></div><ul class="xp-recs__list" role="listbox"></ul></div>');
  const q = m.querySelector('input'), list = m.querySelector('ul');
  let timer = null;
  const draw = async () => {
    const r = await api('GET', B.pick_url.replace('__kind__', rec) + '?q=' + encodeURIComponent(q.value.trim()));
    const rows = (r.body && r.body.data && r.body.data.results) || [];
    if (r.body && r.body.data && r.body.data.available === false) { list.innerHTML = '<li class="xp-icons__empty">The blog is not installed.</li>'; return; }
    const cur = getPath(e.draft.settings, path);
    const chosen = multiple ? (cur || []) : (cur ? [cur] : []);
    list.innerHTML = rows.length ? rows.map((x) => '<li><button type="button" class="menu__item" data-recid="' + x.id + '"' + (chosen.includes(x.id) ? ' aria-current="true"' : '') + '><span class="xp-pick__label">' + esc(x.name) + '</span>' + (chosen.includes(x.id) ? icon('check', 'xp-pick__on') : '') + '</button></li>').join('') : '<li class="xp-icons__empty">Nothing matches</li>';
    rows.forEach((x) => { recordNames[recKey(rec, x.id)] = x.name; });
  };
  q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(draw, 250); });
  list.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-recid]');
    if (!b) return;
    const id = +b.dataset.recid;
    if (multiple) { const cur = getPath(e.draft.settings, path) || []; if (!cur.includes(id)) cur.push(id); setPath(e.draft.settings, path, cur); } else setPath(e.draft.settings, path, id);
    closeMenus(); renderPane(e); touched(e);
    const again = findIn(e, '[data-recpick="' + CSS.escape(path) + '"]'); if (again) again.focus();
  });
  place(m, btn.closest('.xf-records') || btn, 260);
  draw();
  setTimeout(() => q.focus(), 20);
}

/* ---------------------------------------------- a show or hide effect: its rows */
function effectRows(e, f, path, v) {
  const sel = (k, opts) => '<select class="select" data-sel="' + esc(path + '.' + k) + '" aria-label="' + esc(f.label) + '">' + opts.map(([a, l]) => '<option value="' + esc(a) + '"' + (v[k] === a ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</select>';
  const num = (k, unit, min, max, step) => numberControl('xe-' + (path + '.' + k).replace(/[^a-z0-9]/gi, '-'), v[k], unit, { min, max, step, attrs: ' data-num="' + esc(path + '.' + k) + '"' });
  const rows = [row(path + '.effect', f.label, sel('effect', f.options))];
  if (v.effect !== 'none') {
    rows.push(row(path + '.delay', 'Delay', num('delay', 'ms', 0, 30000, 50)), row(path + '.duration', 'Duration', num('duration', 'ms', 0, 10000, 50)));
    if (['left', 'right', 'top', 'bottom', 'back', 'front'].includes(v.effect)) rows.push(row(path + '.distance', 'Distance', num('distance', 'px', 0, 2000, 5)));
    if (['rotate', 'skew'].includes(v.effect)) rows.push(row(path + '.angle', 'Angle', num('angle', 'deg', -360, 360, 5)));
    rows.push(row(path + '.easing', 'Easing', sel('easing', f.easing)));
  }
  return rows.join('');
}

/* the name a menu or module pick shows */
function pickOneName(f, val) {
  if (f.kind === 'theme_menu') {
    if (val === '' || val == null) return f.empty || 'Store menu';
    if (B.store_menus[val]) return B.store_menus[val].label;
    const m = M.find('theme_menu', val);
    return m ? m.name : (f.empty || 'Store menu');
  }
  if (val === '' || val == null) return 'None';
  const mod = M.allModules().find((x) => x.id === +val);
  return mod ? mod.name + ' #' + mod.id : 'None';
}
function pickOne(e, btn) {
  const path = btn.dataset.pickone, kind = btn.dataset.kind, val = getPath(e.draft.settings, path);
  const set = (v) => { setPath(e.draft.settings, path, v); renderPane(e); const b = findIn(e, '[data-pickone="' + CSS.escape(path) + '"]'); if (b) b.focus(); touched(e); };
  const items = [];
  if (btn.dataset.empty != null) items.push({ label: btn.dataset.empty, on: val === '' || val == null, run: () => set('') });
  if (kind === 'theme_menu') {
    Object.entries(B.store_menus).forEach(([k, m]) => items.push({ label: m.label, on: val === k, run: () => set(k) }));
    const own = M.list('theme_menu');
    if (own.length) items.push('sep');
    own.forEach((m) => items.push({ label: m.name, on: +val === m.id, run: () => set(m.id) }));
  } else {
    if (btn.dataset.empty == null) items.push({ label: 'None', on: !val, run: () => set('') });
    const mods = M.allModules().filter((m) => !btn.dataset.mtype || m.type === btn.dataset.mtype);
    if (!mods.length) items.push({ label: 'No modules of this kind yet', run: () => {} });
    mods.forEach((m) => items.push({ label: m.name, meta: '#' + m.id, on: +val === m.id, run: () => set(m.id) }));
  }
  menu(btn, items);
}

/* ------------------------------------------------------------------ editor events */
const getPath = (o, path) => path.split('.').reduce((x, k) => (x == null ? x : x[k]), o);
function setPath(o, path, v) { const ks = path.split('.'); const last = ks.pop(); ks.reduce((x, k) => x[k], o)[last] = v; }

function bind(form, e) {
  const rerender = (focusSel) => {
    renderPane(e);
    if (focusSel) { const f = document.querySelector('body > .xr-modal ' + focusSel) || paneOf(e).querySelector(focusSel); if (f) f.focus({ preventScroll: true }); }
  };
  const changed = (redraw) => { if (redraw) drawSample(e); touched(e); };
  form.addEventListener('submit', (ev) => { ev.preventDefault(); save(e); });
  const nameField = form.querySelector('#xe-name');
  if (nameField) nameField.addEventListener('input', (ev) => { e.draft.name = ev.target.value; changed(e.t === 'breakpoint'); });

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
    const ic = tgt.closest('[data-icon]');
    if (ic) { iconPick(e, ic); return; }
    const pe = tgt.closest('[data-popedit]');
    if (pe) { openPopup(pe.dataset.kind, +pe.dataset.id, pe.dataset.popedit); return; }
    if (tgt.closest('[data-addrule]')) {
      const bps = M.list('breakpoint');
      e.draft.settings.rules.push({ from: bps[0] ? bps[0].id : 'start', to: 'end', items: 2, spacing: M.INHERIT });
      rerender('[data-rule="' + (e.draft.settings.rules.length - 1) + '"] select'); changed(true);
      return;
    }
    const rm = tgt.closest('[data-rm]');
    if (rm) { e.draft.settings.rules.splice(+rm.dataset.rm, 1); rerender('[data-addrule]'); changed(true); return; }
    const c = tgt.closest('[data-choice]');
    if (c) { setPath(e.draft.settings, c.dataset.choice, c.dataset.v); rerender('[data-choice="' + CSS.escape(c.dataset.choice) + '"][data-v="' + CSS.escape(c.dataset.v) + '"]'); changed(true); return; }
    const li = listItemClick(e, tgt);
    if (li) { if (typeof li === 'object') { rerender(li.sel); return; } rerender(li); changed(true); return; }
    const rp = tgt.closest('[data-recpick]');
    if (rp) { recordPick(e, rp); return; }
    const rr = tgt.closest('[data-recrm]');
    if (rr) { const path = rr.dataset.recrm, cur = getPath(e.draft.settings, path); setPath(e.draft.settings, path, Array.isArray(cur) ? cur.filter((x) => x !== +rr.dataset.id) : null); rerender('[data-recpick="' + CSS.escape(path) + '"]'); changed(true); return; }
    const cn = tgt.closest('[data-copynum]');
    if (cn) { const text = '.module-' + cn.dataset.copynum; try { await navigator.clipboard.writeText(text); toast('Copied ' + text); } catch (er) { toast(text, 'info'); } return; }
    if (e.t === 'slider' && sliderClick(ctx(e, rerender), ev)) { changed(true); return; }
    const tb = tgt.closest('[data-tab]');
    if (tb) { e.tab = tb.dataset.tab; rerender('[data-tab="' + tb.dataset.tab + '"]'); return; }
    const po = tgt.closest('[data-pickone]');
    if (po) { pickOne(e, po); return; }
    const im = tgt.closest('[data-image]');
    if (im) { pickImage(e, im); return; }
    const ic2 = tgt.closest('[data-imageclear]');
    if (ic2) { setPath(e.draft.settings, ic2.dataset.imageclear, ''); rerender(); changed(true); return; }
    if (e.t === 'footer' && rowsClick(ctx(e, rerender), ev)) { changed(true); return; }
    if (e.t === 'theme_menu' && menuClick(ctx(e, rerender), ev)) { changed(true); return; }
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
    if (x.matches('[data-text]')) { setPath(e.draft.settings, x.dataset.text, x.value); changed(true); return; }
    if (x.matches('[data-num]')) {
      setPath(e.draft.settings, x.dataset.num, x.value.trim() === '' ? '' : +x.value); changed(true);
      /* the slider's canvas follows a typed offset or size */
      if (e.t === 'slider' && x.id && Number.isFinite(+x.value)) rerender('#' + CSS.escape(x.id));
      return;
    }
    if (e.t === 'theme_menu' && menuInput(ctx(e), ev)) { changed(true); return; }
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
    if (x.id === 'xe-a') {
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
    if (x.matches('[data-toggle]')) { setPath(e.draft.settings, x.dataset.toggle, x.checked); rerender('[data-toggle="' + CSS.escape(x.dataset.toggle) + '"]'); changed(true); return; }
    if (x.matches('[data-checks]')) {
      const path = x.dataset.checks, num = x.dataset.numValues === '1';
      const vals = [...paneOf(e).querySelectorAll('[data-checks="' + CSS.escape(path) + '"]:checked')].map((y) => (num ? +y.value : y.value));
      setPath(e.draft.settings, path, vals); changed(true); return;
    }
    if (e.t === 'theme_menu' && menuChange(ctx(e, rerender), ev)) { changed(true); return; }
    if (x.matches('[data-sel]')) { const v = x.value; setPath(e.draft.settings, x.dataset.sel, /^-?\d+$/.test(v) && typeof getPath(e.draft.settings, x.dataset.sel) === 'number' ? +v : v); rerender('[data-sel="' + CSS.escape(x.dataset.sel) + '"]'); changed(true); return; }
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
  const p = paneOf(e).querySelector('[data-err="' + CSS.escape(key) + '"]');
  if (p) { p.hidden = !msg; p.querySelector('span').textContent = msg || ''; }
}

/* ------------------------------------------------------------------ pickers */
function refPick(e, btn) {
  const key = btn.dataset.ref, kind = btn.dataset.kind;
  const value = getPath(e.draft.settings, key);
  const f = fieldAt(e, key);
  const inh = f ? M.inherited(e.t, f, e.id) : { item: M.def(kind) };
  const set = (v) => { setPath(e.draft.settings, key, v); renderPane(e); const b = findIn(e, '[data-ref="' + CSS.escape(key) + '"]'); if (b) b.focus(); touched(e); };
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

/* a popover under (or over) the button that opened it; Escape, a click outside or a resize closes it */
/* the list is exactly as wide as the field it opens from (min: a floor for icon grids), aligned to
   its left edge; long text is cut inside that width */
function place(m, btn, min) {
  document.body.appendChild(m);
  const fit = () => {
    const field = btn.closest('.xp-refrow') || btn;
    const r = field.getBoundingClientRect();
    const w = Math.max(r.width, min || 0);
    m.style.width = w + 'px';
    m.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px';
    const ht = m.offsetHeight;
    let top = r.bottom + 4; if (top + ht > window.innerHeight - 8) top = Math.max(8, r.top - ht - 4);
    m.style.top = top + 'px';
  };
  fit();
  m._fit = fit;
  setTimeout(() => {
    const off = (ev) => { if (!m.contains(ev.target) && ev.target !== btn) close(); };
    const key = (ev) => { if (ev.key === 'Escape') { ev.stopPropagation(); close(); btn.focus(); } };
    const refit = () => fit();
    const close = () => { m.remove(); document.removeEventListener('mousedown', off); document.removeEventListener('keydown', key, true); window.removeEventListener('resize', refit); };
    m._close = close;
    document.addEventListener('mousedown', off); document.addEventListener('keydown', key, true); window.addEventListener('resize', refit);
  });
}

/* an icon of the store's set, drawn as the store draws it */
const storeIcon = (name) => (B.icons[name] ? '<svg class="xp-sicon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + B.icons[name] + '</svg>' : '');
const iconLabel = (name) => name.replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase());

/* the icon picker: None, then a searchable grid of the store's icons */
function iconPick(e, btn) {
  closeMenus();
  const key = btn.dataset.icon, current = getPath(e.draft.settings, key) || '';
  const m = h('<div class="menu xj-pop xp-icons" role="dialog" aria-label="Pick an icon"><div class="xp-icons__search">' + icon('search') + '<input class="input" type="search" placeholder="Search ' + Object.keys(B.icons).length + ' icons" aria-label="Search icons"></div><div class="xp-icons__grid" role="listbox" aria-label="Icons"></div></div>');
  const grid = m.querySelector('.xp-icons__grid'), q = m.querySelector('input');
  const set = (name) => { setPath(e.draft.settings, key, name); closeMenus(); renderPane(e); const b = findIn(e, '[data-icon="' + CSS.escape(key) + '"]'); if (b) b.focus(); touched(e); };
  const draw = () => {
    const term = q.value.trim().toLowerCase().replace(/\s+/g, '-');
    const names = Object.keys(B.icons).filter((n) => !term || n.includes(term));
    grid.innerHTML = (term ? '' : '<button type="button" class="xp-icons__opt xp-icons__none" role="option" data-name="" aria-selected="' + (current === '') + '">None</button>') +
      names.map((n) => '<button type="button" class="xp-icons__opt" role="option" data-name="' + esc(n) + '" aria-selected="' + (n === current) + '" title="' + esc(iconLabel(n)) + '" aria-label="' + esc(iconLabel(n)) + '">' + storeIcon(n) + '</button>').join('') +
      (names.length ? '' : '<p class="xp-icons__empty">No icons match "' + esc(q.value.trim()) + '"</p>');
  };
  draw();
  q.addEventListener('input', draw);
  grid.addEventListener('click', (ev) => { const o = ev.target.closest('[data-name]'); if (o) set(o.dataset.name); });
  place(m, btn, 240);
  setTimeout(() => q.focus(), 20);
}

/* a popover menu; items may carry a leading color square */
function closeMenus() { document.querySelectorAll('.xj-pop').forEach((m) => (m._close ? m._close() : m.remove())); }
function menu(btn, items, min) {
  closeMenus();
  const m = h('<div class="menu xj-pop xp-pick" role="menu"></div>');
  items.forEach((it) => {
    if (it === 'sep') { if (m.lastElementChild && !m.lastElementChild.matches('hr')) m.appendChild(h('<hr class="menu__sep">')); return; }
    if (it.heading) { m.appendChild(h('<p class="xp-pick__group">' + esc(it.label) + '</p>')); return; }
    const b = h('<button type="button" role="menuitem" class="menu__item' + (it.bad ? ' menu__item--bad' : '') + '"' + (it.on ? ' aria-current="true"' : '') + '>' +
      (it.lead ? '<span class="xp-pick__lead">' + it.lead + '</span>' : it.icon ? icon(it.icon) : '') + '<span class="xp-pick__label">' + esc(it.label) + '</span>' +
      (it.meta ? '<span class="xp-pick__meta">' + esc(it.meta) + '</span>' : '') + (it.on ? icon('check', 'xp-pick__on') : '') + '</button>');
    b.addEventListener('click', () => { closeMenus(); it.run(); });
    m.appendChild(b);
  });
  if (m.lastElementChild && m.lastElementChild.matches('hr')) m.lastElementChild.remove();
  place(m, btn, min);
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
function openPopup(t, id, key, onPick) {
  const v = id ? M.find(t, id) : null;
  const draft = v ? { name: v.name, settings: clone(v.settings) } : { name: '', settings: clone(B.starting[t]) };
  if (!v && t === 'color_scheme') Object.keys(draft.settings).forEach((k) => { draft.settings[k] = (M.def('color') || {}).id || null; });
  const el = h('<div class="xp-popwrap"><div class="xp-popbox" role="dialog" aria-modal="true" aria-label="' + esc(v ? v.name : 'New ' + T(t).one) + '"><aside class="xp-pane xp-pane--pop"></aside></div></div>');
  pop = { t, id: v ? v.id : null, draft, orig: clone(draft), errors: {}, bad: false, el, key, onPick, back: document.activeElement };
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
    if (p.onPick) p.onPick(pickId);
    else if (ed.t === 'color_scheme') ed.draft.settings[p.key] = pickId; else setPath(ed.draft.settings, p.key, pickId);
  }
  if (ed) { renderPane(ed); touched(ed); }
  renderList();
  const again = ed && p.key && paneOf(ed).querySelector('[data-ref="' + CSS.escape(p.key) + '"], [data-role="' + CSS.escape(p.key) + '"]');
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
