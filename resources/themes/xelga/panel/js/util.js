/* Small helpers the panel's scripts share: escaping, icons, colors, fonts and the server calls. */
import ICONS from '../icons.json';

export const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const icon = (name, cls) => '<svg class="icon' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || ICONS.box) + '</svg>';
export const clone = (o) => JSON.parse(JSON.stringify(o));
export const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

export function h(html) {
  const t = document.createElement('template');
  t.innerHTML = html.trim();
  return t.content.firstElementChild;
}

export function toast(text, state) {
  document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state: state || 'good', text } }));
}

/* ---------------------------------------------------------------- colors */
const hexRgb = (hex) => { const n = parseInt(String(hex).slice(1), 16); return [(n >> 16) & 255, (n >> 8) & 255, n & 255]; };
const toHex = (r, g, b) => '#' + [r, g, b].map((x) => Math.max(0, Math.min(255, Math.round(x))).toString(16).padStart(2, '0')).join('').toUpperCase();

/** A color item's settings ({hex, opacity}) as CSS. */
export function colorCss(s) {
  if (!s || !s.hex) return 'transparent';
  const a = s.opacity == null ? 100 : +s.opacity;
  if (a >= 100) return s.hex;
  const [r, g, b] = hexRgb(s.hex);
  return 'rgba(' + r + ', ' + g + ', ' + b + ', ' + +(a / 100).toFixed(2) + ')';
}
export const colorText = (s) => (!s ? '' : (+s.opacity >= 100 ? s.hex : s.hex + ' ' + s.opacity + '%'));

/** "#1F6FEB", "#1f6", "rgb(31, 111, 235)" or "rgba(31, 111, 235, .5)" to {hex, opacity}, or null. */
export function parseColor(text) {
  const t = String(text || '').trim();
  let m = t.match(/^#?([0-9a-f]{3}|[0-9a-f]{6})$/i);
  if (m) {
    let x = m[1];
    if (x.length === 3) x = x.split('').map((c) => c + c).join('');
    return { hex: '#' + x.toUpperCase(), opacity: 100 };
  }
  m = t.match(/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(\d*\.?\d+)\s*)?\)$/i);
  if (m && [m[1], m[2], m[3]].every((v) => +v <= 255)) {
    const a = m[4] == null ? 1 : +m[4];
    if (a < 0 || a > 1) return null;
    return { hex: toHex(+m[1], +m[2], +m[3]), opacity: Math.round(a * 100) };
  }
  return null;
}

function over(fg, bg) {
  const f = hexRgb(fg.hex), b = hexRgb(bg.hex), a = (fg.opacity == null ? 100 : fg.opacity) / 100;
  return { hex: toHex(...f.map((x, i) => x * a + b[i] * (1 - a))), opacity: 100 };
}
function lum(c) {
  return hexRgb(c.hex).map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); })
    .reduce((s, x, i) => s + x * [0.2126, 0.7152, 0.0722][i], 0);
}
/** The WCAG contrast of a text color on a background (either may be see-through; the page under is white). */
export function contrast(fg, bg) {
  const B = over(bg, { hex: '#FFFFFF', opacity: 100 });
  const F = over(fg, B);
  const a = lum(F), b = lum(B);
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

/* ---------------------------------------------------------------- fonts */
let FONTS = { google: [], system: [], weights: {} };
export function setFonts(f) { FONTS = f; }
export const fonts = () => FONTS;
export const fontMeta = (s) => (s ? (FONTS[s.source] || []).find((f) => f.family === s.family) || null : null);
export const weightName = (w) => FONTS.weights[w] || String(w);
export const fontText = (s) => (s ? s.family + ' ' + weightName(s.weight) + (s.style === 'italic' ? ' italic' : '') : '');

const loaded = new Set();
/** Loads a Google font's variant for the samples (once). */
export function ensureFont(s) {
  if (!s || s.source !== 'google' || !fontMeta(s)) return;
  const key = s.family + ':' + (s.style === 'italic' ? 1 : 0) + ',' + s.weight;
  if (loaded.has(key)) return;
  loaded.add(key);
  const l = document.createElement('link');
  l.rel = 'stylesheet';
  l.href = 'https://fonts.googleapis.com/css2?family=' + encodeURIComponent(s.family).replace(/%20/g, '+') + ':ital,wght@' + (s.style === 'italic' ? 1 : 0) + ',' + s.weight + '&display=swap';
  document.head.appendChild(l);
}
export function fontStyle(s) {
  if (!s) return '';
  const m = fontMeta(s);
  const fam = s.source === 'system' ? (m ? m.stack : 'system-ui, sans-serif') : '"' + s.family + '", ' + ({ Serif: 'serif', Mono: 'monospace', Handwriting: 'cursive' }[m && m.category] || 'sans-serif');
  return 'font-family:' + fam.replace(/"/g, "'") + ';font-weight:' + (+s.weight || 400) + ';font-style:' + (s.style === 'italic' ? 'italic' : 'normal');
}

/* ---------------------------------------------------------------- server */
const token = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
/** A JSON call; resolves with {ok, status, body}. A network failure resolves with status 0. */
export async function api(method, url, data) {
  try {
    const r = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      body: data === undefined ? undefined : JSON.stringify(data),
    });
    let body = null;
    try { body = await r.json(); } catch (e) { body = null; }
    return { ok: r.ok, status: r.status, body };
  } catch (e) {
    return { ok: false, status: 0, body: null };
  }
}

/* ---------------------------------------------------------------- dialogs */
/** A kit modal with buttons; resolves with the pressed button's id, or null when closed. */
export function modal(o) {
  return new Promise((resolve) => {
    const ov = h('<div class="overlay xj-overlay"><div class="modal' + (o.wide ? ' modal--wide' : '') + '" role="dialog" aria-modal="true" aria-labelledby="xp-mt"><div class="modal__head"><h2 class="modal__title" id="xp-mt">' + esc(o.title) + '</h2><button type="button" class="btn btn--ghost btn--icon" data-x aria-label="Close">' + icon('x') + '</button></div>' +
      (o.body ? '<div class="modal__body">' + o.body + '</div>' : '') + '<div class="modal__foot"></div></div></div>');
    const foot = ov.querySelector('.modal__foot');
    const back = document.activeElement;
    const close = (v) => { ov.remove(); document.removeEventListener('keydown', key, true); if (back && back.focus) back.focus(); resolve(v); };
    const key = (e) => { if (e.key === 'Escape') { e.stopPropagation(); close(null); } };
    (o.buttons || [{ id: 'ok', label: 'OK', kind: 'primary' }]).forEach((b) => {
      const el = h('<button type="button" class="btn btn--' + (b.kind || 'secondary') + '">' + esc(b.label) + '</button>');
      el.addEventListener('click', () => close(b.id));
      foot.appendChild(el);
    });
    ov.querySelector('[data-x]').addEventListener('click', () => close(null));
    ov.addEventListener('mousedown', (e) => { if (e.target === ov) close(null); });
    document.addEventListener('keydown', key, true);
    document.body.appendChild(ov);
    const f = foot.querySelector('.btn--danger-confirm, .btn--primary') || foot.querySelector('.btn');
    if (f) setTimeout(() => f.focus(), 20);
  });
}
export const confirmDelete = (name) => modal({ title: "Delete '" + name + "'?", buttons: [{ id: 'no', label: 'Cancel' }, { id: 'yes', label: 'Delete', kind: 'danger-confirm' }] }).then((r) => r === 'yes');
