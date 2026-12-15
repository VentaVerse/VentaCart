/* The row and column editor that places saved modules (footers now, layouts later). Rows stack;
   "+ Row" adds one between any two. A new row starts with one column; "+" adds columns (up to
   six), each removable, widths in twelfths, changed by dragging a column's edge or with the arrow
   keys on it. Clicking a row's or a column's bar opens its settings and Status in a wide dialog;
   "+ Module" opens a grouped list of the saved modules. The settings live in the item's
   settings.rows, saved with the rest of the item. */

const MAX_COLS = 6;
const clone = (o) => JSON.parse(JSON.stringify(o));

/** Short marks for a Status that is not the plain "on for everyone everywhere". */
export function statusMarks(st) {
  if (!st) return [];
  const out = [];
  if (st.enabled === false) out.push(['off', 'Off']);
  if (st.admin_only) out.push(['admin', 'Admin only']);
  if (st.show_from || st.show_until) out.push(['dates', 'Dates']);
  if (st.devices && st.devices.length < 3) out.push(['devices', st.devices.length ? st.devices.map((d) => d[0].toUpperCase() + d.slice(1)).join(', ') : 'No devices']);
  if (st.customers === 'signed_in') out.push(['who', 'Signed in']);
  if (st.customers === 'guests') out.push(['who', 'Guests']);
  if (st.customer_groups && st.customer_groups.length && st.customers !== 'guests') out.push(['who', st.customer_groups.length === 1 ? '1 group' : st.customer_groups.length + ' groups']);
  return out;
}
const marksHtml = (c, st) => statusMarks(st).map(([k, l]) => '<span class="xr-mark xr-mark--' + k + '">' + c.esc(l) + '</span>').join('');

/** Widths that share twelve evenly, the first columns taking what is left over. */
function evenWidths(n) {
  const base = Math.floor(12 / n), extra = 12 - base * n;
  return Array.from({ length: n }, (_, i) => base + (i < extra ? 1 : 0));
}

export function rowsArea(c) {
  const { e, esc, icon } = c;
  const rows = e.draft.settings.rows || [];
  const add = (at) => '<div class="xr-add"><button type="button" class="btn btn--ghost btn--row xr-add__btn" data-addrow="' + at + '">' + icon('plus') + '<span>Row</span></button></div>';
  let html = '<div class="xr" aria-label="Rows">' + add(0);
  rows.forEach((r, ri) => {
    html += '<section class="xr-row" data-row="' + ri + '" aria-label="Row ' + (ri + 1) + '">' +
      '<div class="xr-bar"><button type="button" class="xr-bar__main" data-rowedit="' + ri + '">' + icon('layout') + '<b>Row ' + (ri + 1) + '</b>' + marksHtml(c, r.status) + '<span class="xr-bar__hint">Settings</span></button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-rowmove="' + ri + '" data-dir="-1" aria-label="Move row ' + (ri + 1) + ' up"' + (ri === 0 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-rowmove="' + ri + '" data-dir="1" aria-label="Move row ' + (ri + 1) + ' down"' + (ri === rows.length - 1 ? ' disabled' : '') + '>' + icon('down') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-rowdup="' + ri + '" aria-label="Duplicate row ' + (ri + 1) + '">' + icon('copy') + '</button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-rowdel="' + ri + '" aria-label="Remove row ' + (ri + 1) + '">' + icon('trash') + '</button></div>' +
      '<div class="xr-cols">' + r.columns.map((col, ci) => columnHtml(c, r, ri, col, ci)).join('') +
      (r.columns.length < MAX_COLS ? '<button type="button" class="xr-addcol" data-addcol="' + ri + '" aria-label="Add a column to row ' + (ri + 1) + '">' + icon('plus') + '</button>' : '') + '</div></section>' + add(ri + 1);
  });
  if (!rows.length) html += '<p class="xr-empty">No rows yet.</p>';
  html += '</div>';
  return [html + modalHtml(c)];
}

function columnHtml(c, r, ri, col, ci) {
  const { esc, icon, B } = c;
  const mods = (col.modules || []).map((id, mi) => {
    const m = c.M.allModules().find((x) => x.id === id);
    const type = m && B.module_type_keys[m.type] ? B.module_type_keys[m.type].label : 'Module';
    return '<li class="xr-mod"><button type="button" class="xr-mod__main" data-modopen="' + ri + '.' + ci + '.' + mi + '">' + icon('box') + '<span class="xr-mod__type">' + esc(type) + '</span><span class="xr-mod__name">' + esc(m ? m.name : 'Missing module') + '</span><span class="xr-mod__num">#' + id + '</span></button>' +
      '<button type="button" class="btn btn--ghost btn--row btn--icon" data-modrm="' + ri + '.' + ci + '.' + mi + '" aria-label="Take ' + esc(m ? m.name : 'it') + ' out of this column">' + icon('x') + '</button></li>';
  }).join('');
  return '<div class="xr-col" data-col="' + ri + '.' + ci + '" style="grid-column: span ' + col.width + '">' +
    '<div class="xr-col__bar"><button type="button" class="xr-col__main" data-coledit="' + ri + '.' + ci + '"><span>Column</span><b class="xr-col__w">' + col.width + '/12</b>' + marksHtml(c, col.status) + '</button>' +
    (r.columns.length > 1 ? '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-coldel="' + ri + '.' + ci + '" aria-label="Remove this column">' + icon('x') + '</button>' : '') + '</div>' +
    (mods ? '<ul class="xr-mods">' + mods + '</ul>' : '') +
    '<button type="button" class="btn btn--secondary btn--row xr-addmod" data-addmod="' + ri + '.' + ci + '">' + icon('plus') + '<span>Module</span></button>' +
    '<button type="button" class="xr-size" data-colsize="' + ri + '.' + ci + '" aria-label="Column width, ' + col.width + ' of 12. Arrow keys change it." title="Drag to change the width">' + icon('drag') + '</button></div>';
}

/* the settings dialog of the footer, a row or a column, drawn with the editor so its fields bind */
function modalHtml(c) {
  const { e, esc, icon, area, schemaGroups } = c;
  const m = e.modal;
  if (!m) return '';
  let title, parts;
  const s = e.draft.settings;
  if (m.kind === 'footer') {
    title = 'Footer settings';
    parts = schemaGroups(e, 'footer', s, '');
  } else if (m.kind === 'row') {
    const r = s.rows[m.r];
    if (!r) return '';
    title = 'Row ' + (m.r + 1);
    parts = schemaGroups(e, 'row', r.settings, 'rows.' + m.r + '.settings.').concat(schemaGroups(e, 'status', r.status, 'rows.' + m.r + '.status.'));
  } else {
    const col = s.rows[m.r] && s.rows[m.r].columns[m.c];
    if (!col) return '';
    title = 'Row ' + (m.r + 1) + ', column ' + (m.c + 1);
    parts = [c.row('rows.' + m.r + '.columns.' + m.c + '.width', 'Width', c.numberControl('xr-w', col.width, 'of 12', { min: 1, max: 12, attrs: ' data-colwidth="' + m.r + '.' + m.c + '"' }), { for: 'xr-w' })]
      .concat(schemaGroups(e, 'column', col.settings, 'rows.' + m.r + '.columns.' + m.c + '.settings.'), schemaGroups(e, 'status', col.status, 'rows.' + m.r + '.columns.' + m.c + '.status.'));
  }
  return '<div class="xp-popwrap xr-modal" data-modalwrap><div class="xp-popbox" role="dialog" aria-modal="true" aria-labelledby="xr-modal-title"><div class="xp-ed">' +
    '<header class="xp-ed__head"><div class="xp-ed__titles"><h2 class="xp-ed__title" id="xr-modal-title">' + esc(title) + '</h2></div><div class="xp-ed__acts"><button type="button" class="btn btn--primary" data-modalclose>Done</button></div></header>' +
    '<div class="xp-ed__body">' + area(parts) + '</div></div></div></div>';
}

const at = (s) => s.split('.').map(Number);
function rowsOf(c) { return c.e.draft.settings.rows; }

/** Handles a click inside the row editor; true when it changed something. */
export function rowsClick(c, ev) {
  const t = ev.target, rows = rowsOf(c), { e, B } = c;
  let x;
  if ((x = t.closest('[data-footersettings]'))) { e.modal = { kind: 'footer' }; c.rerender('[data-modalclose]'); return false; }
  if ((x = t.closest('[data-modalclose]')) || (t.matches('[data-modalwrap]'))) { const back = e.modalBack; e.modal = null; c.rerender(back); return false; }
  if ((x = t.closest('[data-addrow]'))) { rows.splice(+x.dataset.addrow, 0, clone(B.new_row)); c.rerender('[data-rowedit="' + x.dataset.addrow + '"]'); return true; }
  if ((x = t.closest('[data-rowmove]'))) { const i = +x.dataset.rowmove, j = i + +x.dataset.dir; if (j < 0 || j >= rows.length) return false; [rows[i], rows[j]] = [rows[j], rows[i]]; c.rerender('[data-rowedit="' + j + '"]'); return true; }
  if ((x = t.closest('[data-rowdup]'))) { const i = +x.dataset.rowdup; rows.splice(i + 1, 0, clone(rows[i])); c.rerender('[data-rowedit="' + (i + 1) + '"]'); return true; }
  if ((x = t.closest('[data-rowdel]'))) { rows.splice(+x.dataset.rowdel, 1); c.rerender('[data-addrow]'); return true; }
  if ((x = t.closest('[data-rowedit]'))) { e.modal = { kind: 'row', r: +x.dataset.rowedit }; e.modalBack = '[data-rowedit="' + x.dataset.rowedit + '"]'; c.rerender('[data-modalclose]'); return false; }
  if ((x = t.closest('[data-coledit]'))) { const [r, ci] = at(x.dataset.coledit); e.modal = { kind: 'column', r, c: ci }; e.modalBack = '[data-coledit="' + x.dataset.coledit + '"]'; c.rerender('[data-modalclose]'); return false; }
  if ((x = t.closest('[data-addcol]'))) {
    const r = rows[+x.dataset.addcol];
    if (r.columns.length >= MAX_COLS) return false;
    r.columns.push(clone(B.new_column));
    evenWidths(r.columns.length).forEach((w, i) => { r.columns[i].width = w; });
    c.rerender('[data-coledit="' + x.dataset.addcol + '.' + (r.columns.length - 1) + '"]');
    return true;
  }
  if ((x = t.closest('[data-coldel]'))) {
    const [r, ci] = at(x.dataset.coldel), row = rows[r];
    if (row.columns.length < 2) return false;
    row.columns.splice(ci, 1);
    evenWidths(row.columns.length).forEach((w, i) => { row.columns[i].width = w; });
    c.rerender('[data-addcol="' + r + '"]');
    return true;
  }
  if ((x = t.closest('[data-modrm]'))) { const [r, ci, mi] = at(x.dataset.modrm); rows[r].columns[ci].modules.splice(mi, 1); c.rerender('[data-addmod="' + r + '.' + ci + '"]'); return true; }
  if ((x = t.closest('[data-modopen]'))) {
    const [r, ci, mi] = at(x.dataset.modopen), id = rows[r].columns[ci].modules[mi], m = c.M.allModules().find((y) => y.id === id);
    if (m) c.editModule(m.type, m.id);
    return false;
  }
  if ((x = t.closest('[data-addmod]'))) { addModule(c, x); return false; }
  return false;
}

/* "+ Module": the saved modules grouped by their kind, then a new module of any kind */
function addModule(c, btn) {
  const [r, ci] = at(btn.dataset.addmod), col = rowsOf(c)[r].columns[ci], { B, M } = c;
  const types = B.module_type_keys;
  const place = (id) => { if (!col.modules.includes(id)) col.modules.push(id); c.rerender('[data-addmod="' + btn.dataset.addmod + '"]'); c.changed(); };
  const items = [];
  const mods = M.allModules();
  if (!mods.length) items.push({ label: 'No modules yet', run: () => {} });
  let group = null;
  mods.slice().sort((a, b) => (types[a.type].group).localeCompare(types[b.type].group) || a.name.localeCompare(b.name)).forEach((m) => {
    const g = types[m.type].group;
    if (g !== group) { items.push({ label: g, heading: true }); group = g; }
    const placed = col.modules.includes(m.id);
    items.push({ label: m.name, meta: types[m.type].label + ' #' + m.id, on: placed, run: () => { if (!placed) place(m.id); } });
  });
  items.push('sep', { label: 'New module', icon: 'plus', run: () => {
    const kinds = [];
    let g2 = null;
    Object.entries(types).forEach(([k, t]) => { if (t.group !== g2) { kinds.push({ label: t.group, heading: true }); g2 = t.group; } kinds.push({ label: t.label, run: () => c.newModule(k, place) }); });
    c.menu(btn, kinds, 260);
  } });
  c.menu(btn, items, 260);
}

/** Dragging a column's edge and the arrow keys on it; the width in the column dialog. */
export function bindRows(c, form) {
  const rows = () => rowsOf(c);
  const resize = (key, delta) => {
    const [r, ci] = at(key), cols = rows()[r].columns, col = cols[ci], next = cols[ci + 1];
    const total = cols.reduce((s, x) => s + x.width, 0);
    let w = Math.max(1, Math.min(12, col.width + delta));
    if (next) {
      const give = w - col.width;
      if (next.width - give < 1) w = col.width + next.width - 1;
      next.width -= w - col.width;
    } else if (total - col.width + w > 12) {
      w = 12 - (total - col.width);
    }
    if (w === col.width) return false;
    col.width = w;
    return true;
  };
  form.addEventListener('keydown', (ev) => {
    const h = ev.target.closest('[data-colsize]');
    if (!h || (ev.key !== 'ArrowLeft' && ev.key !== 'ArrowRight')) return;
    ev.preventDefault();
    if (resize(h.dataset.colsize, ev.key === 'ArrowRight' ? 1 : -1)) { c.rerender('[data-colsize="' + h.dataset.colsize + '"]'); c.changed(); }
  });
  form.addEventListener('pointerdown', (ev) => {
    const h = ev.target.closest('[data-colsize]');
    if (!h) return;
    ev.preventDefault();
    const grid = h.closest('.xr-cols'), unit = grid.getBoundingClientRect().width / 12, key = h.dataset.colsize;
    let startX = ev.clientX, moved = false;
    const move = (e2) => {
      const steps = Math.trunc((e2.clientX - startX) / unit);
      if (steps && resize(key, steps)) {
        startX += steps * unit; moved = true;
        const [r, ci] = at(key);
        grid.querySelectorAll('.xr-col').forEach((el, i) => { el.style.gridColumn = 'span ' + rows()[r].columns[i].width; el.querySelector('.xr-col__w').textContent = rows()[r].columns[i].width + '/12'; });
        void ci;
      }
    };
    const up = () => { document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up); if (moved) { c.rerender('[data-colsize="' + key + '"]'); c.changed(); } };
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', up);
  });
  form.addEventListener('input', (ev) => {
    const w = ev.target.closest('[data-colwidth]');
    if (!w) return;
    const [r, ci] = at(w.dataset.colwidth), col = rows()[r] && rows()[r].columns[ci];
    const n = Math.round(+w.value);
    if (col && n >= 1 && n <= 12) { col.width = n; c.changed(); }
  });
  const wrap = form.querySelector('[data-modalwrap]');
  if (wrap) {
    wrap.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !document.querySelector('.xj-pop')) { ev.stopPropagation(); form.querySelector('[data-modalclose]').click(); } });
  }
}
