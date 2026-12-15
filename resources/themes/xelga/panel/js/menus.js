/* A menu of the theme's own: items pointing at a category, an information page, the brand list
   or a link; reordered with up and down, nested one level (indent under the item above, or
   back out), an icon each; a top item can open a mega panel of 2 to 4 columns, each a category
   with its children or a short list of links, with an optional photo and its link. The two
   store menus come from core and are shown, not edited. */

const KINDS = [['category', 'Category'], ['page', 'Page'], ['brands', 'All brands'], ['link', 'Link']];
const blankItem = () => ({ kind: 'link', label: '', target: '', icon: '', children: [], mega: { on: false, columns: 3, cols: [], photo: '', photo_link: '' } });

export function menuArea(c) {
  const { e, esc, icon, group } = c;
  const items = e.draft.settings.items || [];
  const rows = items.map((it, i) => itemHtml(c, it, String(i), i, items.length, true)).join('');
  return [group('theme_menu:items', 'Items', ['<div class="xm-list">' + (rows || '<p class="xr-empty">No items yet.</p>') +
    '<button type="button" class="btn btn--secondary btn--row" data-miadd>' + icon('plus') + '<span>Add item</span></button></div>'])];
}

function targetControl(c, it, path) {
  const { esc, B } = c;
  const T = B.targets || { categories: [], pages: [] };
  const sel = (list, label) => '<select class="select" data-mif="target" data-mi="' + path + '" aria-label="' + label + '"><option value="">' + label + '</option>' +
    list.map((x) => '<option value="' + x.id + '"' + (+it.target === x.id ? ' selected' : '') + '>' + esc(x.name) + '</option>').join('') + '</select>';
  if (it.kind === 'category') return sel(T.categories, 'Pick a category');
  if (it.kind === 'page') return sel(T.pages, 'Pick a page');
  if (it.kind === 'link') return '<input class="input" data-mif="target" data-mi="' + path + '" placeholder="/sale or https://example.com" aria-label="Link" value="' + esc(it.target || '') + '">';
  return '<span class="xf-note">The store\'s brand list</span>';
}

function itemHtml(c, it, path, index, count, top) {
  const { esc, icon, storeIcon, iconLabel } = c;
  const err = c.errOf('items.' + path);
  const head = '<div class="xm-item__row">' +
    '<select class="select xm-item__kind" data-mif="kind" data-mi="' + path + '" aria-label="Points at">' + KINDS.map(([k, l]) => '<option value="' + k + '"' + (it.kind === k ? ' selected' : '') + '>' + l + '</option>').join('') + '</select>' +
    '<input class="input xm-item__label" data-mif="label" data-mi="' + path + '" maxlength="60" placeholder="Name" aria-label="Name" value="' + esc(it.label || '') + '">' +
    '<span class="xm-item__target">' + targetControl(c, it, path) + '</span>' +
    '<button type="button" class="xp-ref xp-iconref xm-item__icon" data-icon="items.' + path.replace(/\.(\d+)$/, '.children.$1') + '.icon" aria-label="Icon: ' + esc(it.icon ? iconLabel(it.icon) : 'none') + '">' + (it.icon ? '<span class="xp-ref__lead">' + storeIcon(it.icon) + '</span>' : '') + '<span class="xp-ref__val">' + esc(it.icon ? iconLabel(it.icon) : 'No icon') + '</span>' + icon('down') + '</button>' +
    '<span class="xm-item__acts">' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-mimove="' + path + '" data-dir="-1" aria-label="Move up"' + (index === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-mimove="' + path + '" data-dir="1" aria-label="Move down"' + (index === count - 1 ? ' disabled' : '') + '>' + icon('down') + '</button>' +
    (top ? (index > 0 ? '<button type="button" class="btn btn--ghost btn--row btn--icon" data-miin="' + path + '" aria-label="Put under the item above">' + icon('right') + '</button>' : '')
      : '<button type="button" class="btn btn--ghost btn--row btn--icon" data-miout="' + path + '" aria-label="Take out to the top level">' + icon('left') + '</button>') +
    (top ? '<button type="button" class="btn btn--ghost btn--row' + (it.mega && it.mega.on ? ' is-on' : '') + '" data-mimega="' + path + '" aria-pressed="' + !!(it.mega && it.mega.on) + '">' + icon('columns') + '<span>Mega panel</span></button>' : '') +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-mirm="' + path + '" aria-label="Remove ' + esc(it.label || 'item') + '">' + icon('trash') + '</button></span></div>' +
    (err ? '<p class="field__error">' + icon('alert') + '<span>' + esc(err) + '</span></p>' : '');
  const kids = top && it.children && it.children.length ? '<div class="xm-kids">' + it.children.map((k, j) => itemHtml(c, k, path + '.' + j, j, it.children.length, false)).join('') + '</div>' : '';
  const mega = top && it.mega && it.mega.on ? megaHtml(c, it.mega, path) : '';
  return '<div class="xm-item' + (top ? '' : ' xm-item--kid') + '">' + head + mega + kids + '</div>';
}

function megaHtml(c, mg, path) {
  const { esc, icon, numberControl, B } = c;
  const cats = (B.targets || { categories: [] }).categories;
  const cols = Array.from({ length: mg.columns }, (_, i) => mg.cols[i] || { kind: 'category', category: null, links: [] });
  return '<div class="xm-mega"><div class="xm-mega__head"><span class="xf-row__label">Columns</span>' + numberControl('xm-mc-' + path, mg.columns, '', { min: 2, max: 4, label: 'Columns', attrs: ' data-mimegacount="' + path + '"' }) +
    '<span class="xf-row__label">Photo</span><button type="button" class="btn btn--secondary btn--row" data-image="items.' + path + '.mega.photo">' + icon('image') + '<span>' + (mg.photo ? esc(mg.photo.split('/').pop()) : 'Choose an image') + '</span></button>' +
    (mg.photo ? '<input class="input xm-mega__link" data-mif="photo_link" data-mi="' + path + '" placeholder="Photo link, /sale" aria-label="Photo link" value="' + esc(mg.photo_link || '') + '">' : '') + '</div>' +
    '<div class="xm-mega__cols">' + cols.map((col, ci) => '<div class="xm-mega__col"><select class="select" data-mcol="' + path + '.' + ci + '" data-mcf="kind" aria-label="Column ' + (ci + 1) + ' shows"><option value="category"' + (col.kind === 'category' ? ' selected' : '') + '>A category and its children</option><option value="links"' + (col.kind === 'links' ? ' selected' : '') + '>Links</option></select>' +
      (col.kind === 'category'
        ? '<select class="select" data-mcol="' + path + '.' + ci + '" data-mcf="category" aria-label="Column ' + (ci + 1) + ' category"><option value="">Pick a category</option>' + cats.map((x) => '<option value="' + x.id + '"' + (+col.category === x.id ? ' selected' : '') + '>' + esc(x.name) + '</option>').join('') + '</select>'
        : (col.links || []).map((l, li) => '<div class="xm-mega__link"><input class="input" data-mlink="' + path + '.' + ci + '.' + li + '" data-mlf="label" placeholder="Name" aria-label="Link name" value="' + esc(l.label) + '"><input class="input" data-mlink="' + path + '.' + ci + '.' + li + '" data-mlf="url" placeholder="/sale" aria-label="Link" value="' + esc(l.url) + '">' +
          '<button type="button" class="btn btn--ghost btn--row btn--icon" data-mlrm="' + path + '.' + ci + '.' + li + '" aria-label="Remove link">' + icon('x') + '</button></div>').join('') +
          ((col.links || []).length < 12 ? '<button type="button" class="btn btn--ghost btn--row" data-mladd="' + path + '.' + ci + '">' + icon('plus') + '<span>Link</span></button>' : '')) +
      '</div>').join('') + '</div></div>';
}

/* "0" or "0.2" to the list holding the item and its index */
function locate(items, path) {
  const p = path.split('.').map(Number);
  return p.length === 1 ? [items, p[0]] : [items[p[0]].children, p[1]];
}
function ensureCols(mg) { while (mg.cols.length < mg.columns) mg.cols.push({ kind: 'category', category: null, links: [] }); return mg; }

export function menuClick(c, ev) {
  const t = ev.target, items = c.e.draft.settings.items;
  let x;
  if (t.closest('[data-miadd]')) { items.push(blankItem()); c.rerender('[data-mi="' + (items.length - 1) + '"][data-mif="label"]'); return true; }
  if ((x = t.closest('[data-mimove]'))) { const [list, i] = locate(items, x.dataset.mimove), j = i + +x.dataset.dir; if (j < 0 || j >= list.length) return false; [list[i], list[j]] = [list[j], list[i]]; c.rerender(); return true; }
  if ((x = t.closest('[data-mirm]'))) { const [list, i] = locate(items, x.dataset.mirm); list.splice(i, 1); c.rerender('[data-miadd]'); return true; }
  if ((x = t.closest('[data-miin]'))) {
    const i = +x.dataset.miin, it = items[i], above = items[i - 1];
    if (!above) return false;
    items.splice(i, 1);
    above.children = above.children || [];
    above.children.push({ kind: it.kind, label: it.label, target: it.target, icon: it.icon }, ...(it.children || []).map((k) => ({ kind: k.kind, label: k.label, target: k.target, icon: k.icon })));
    c.rerender(); return true;
  }
  if ((x = t.closest('[data-miout]'))) {
    const [p, j] = x.dataset.miout.split('.').map(Number), kid = items[p].children.splice(j, 1)[0];
    items.splice(p + 1, 0, Object.assign(blankItem(), kid, { children: [] }));
    c.rerender(); return true;
  }
  if ((x = t.closest('[data-mimega]'))) { const it = items[+x.dataset.mimega]; it.mega = ensureCols(Object.assign({ on: false, columns: 3, cols: [], photo: '', photo_link: '' }, it.mega)); it.mega.on = !it.mega.on; c.rerender('[data-mimega="' + x.dataset.mimega + '"]'); return true; }
  if ((x = t.closest('[data-mladd]'))) { const [i, ci] = x.dataset.mladd.split('.').map(Number), mg = ensureCols(items[i].mega); mg.cols[ci].links.push({ label: '', url: '' }); c.rerender(); return true; }
  if ((x = t.closest('[data-mlrm]'))) { const [i, ci, li] = x.dataset.mlrm.split('.').map(Number); items[i].mega.cols[ci].links.splice(li, 1); c.rerender(); return true; }
  return false;
}

export function menuInput(c, ev) {
  const x = ev.target, items = c.e.draft.settings.items;
  if (x.matches('input[data-mif]')) {
    const [list, i] = locate(items, x.dataset.mi), it = list[i];
    if (x.dataset.mif === 'photo_link') it.mega.photo_link = x.value; else it[x.dataset.mif] = x.value;
    return true;
  }
  if (x.matches('[data-mlink]')) { const [i, ci, li] = x.dataset.mlink.split('.').map(Number); items[i].mega.cols[ci].links[li][x.dataset.mlf] = x.value; return true; }
  if (x.matches('[data-mimegacount]')) {
    const n = Math.round(+x.value);
    if (n >= 2 && n <= 4) { const mg = items[+x.dataset.mimegacount].mega; mg.columns = n; ensureCols(mg); }
    return true;
  }
  return false;
}

export function menuChange(c, ev) {
  const x = ev.target, items = c.e.draft.settings.items;
  if (x.matches('select[data-mif]')) {
    const [list, i] = locate(items, x.dataset.mi), it = list[i];
    if (x.dataset.mif === 'kind') { it.kind = x.value; it.target = ''; c.rerender('[data-mi="' + x.dataset.mi + '"][data-mif="kind"]'); } else it.target = x.value ? +x.value : '';
    return true;
  }
  if (x.matches('[data-mcol]')) {
    const [i, ci] = x.dataset.mcol.split('.').map(Number), col = ensureCols(items[i].mega).cols[ci];
    if (x.dataset.mcf === 'kind') { col.kind = x.value; c.rerender('[data-mcol="' + x.dataset.mcol + '"][data-mcf="kind"]'); } else col.category = x.value ? +x.value : null;
    return true;
  }
  if (x.matches('[data-mimegacount]')) { c.rerender(); return true; }
  return false;
}

/** The read-only view of a store menu (core's main or footer menu). */
export function storeMenuArea(c, ref) {
  const { esc, icon, group, B } = c;
  const m = B.store_menus[ref] || { items: [] };
  const list = (nodes) => '<ul class="xm-store">' + nodes.map((n) => '<li>' + icon('check') + '<span>' + esc(n.label) + '</span>' + (n.children && n.children.length ? list(n.children) : '') + '</li>').join('') + '</ul>';
  return [group('theme_menu:store', 'Items', ['<div class="xm-list">' + (m.items.length ? list(m.items) : '<p class="xr-empty">This menu is empty.</p>') +
    '<p class="xf-note">' + (ref === 'store:main' ? 'Edited under Catalog (categories shown in the store menu) and Content > Menus.' : 'Edited under Content > Menus.') + '</p></div>'])];
}
