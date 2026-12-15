/* Small samples: one in each list row and one at the top of the editor (a swatch, a font line,
   a button). The real look is checked on the store itself. */
import { esc, icon, colorCss, colorText, fontStyle, ensureFont, fontText, contrast } from './util.js';
import * as M from './model.js';

const RADIUS = { skin: 8, square: 0, soft: 6, round: 999 };
const PAD = { small: '5px 10px', regular: '9px 18px', large: '13px 26px' };
const SCREENS = [['desktop', 'monitor'], ['laptop', 'laptop'], ['tablet', 'tablet'], ['phone', 'phone']];
const attr = (s) => esc(s);

/* ---------------------------------------------------------------- variables */
function variable(t, s, big) {
  if (t === 'breakpoint') return '<span class="xs-bp"><span class="xs-bp__fill" style="width:' + Math.min(100, (s.px / 1920) * 100) + '%"></span></span>';
  if (t === 'color') return '<span class="xs-sw' + (big ? ' xs-sw--big' : '') + '"><span style="background:' + attr(colorCss(s)) + '"></span></span>';
  if (t === 'font') { ensureFont(s); return '<span class="xs-font" style="' + attr(fontStyle(s)) + '">Aa</span>'; }
  if (t === 'font_size') return '<span class="xs-size" style="font-size:' + Math.min(+s.px, 28) + 'px;' + attr(M.R.defaultFont()) + '">Aa</span>';
  if (t === 'spacing') return '<span class="xs-gap"><i></i><span style="width:' + Math.min(+s.px, 60) + 'px"></span><i></i></span>';
  if (t === 'items_per_row') {
    const w = { desktop: 28, laptop: 22, tablet: 16, phone: 10 };
    return '<span class="xs-ipr">' + SCREENS.map(([k]) => '<span class="xs-ipr__c"><span class="xs-ipr__s" style="width:' + w[k] + 'px">' +
      Array.from({ length: Math.min(s.sizes[k].items, 12) }, () => '<i></i>').join('') + '</span><b>' + s.sizes[k].items + '</b></span>').join('') + '</span>';
  }
  if (t === 'color_scheme') {
    const c = (k) => attr(colorCss((M.pick('color', s[k]) || {}).settings));
    return '<span class="xs-sc" style="background:' + c('background') + ';border-color:' + c('lines') + '"><b style="color:' + c('text') + '">Aa</b><i style="background:' + c('accent') + '"></i><em style="background:' + c('button') + ';color:' + c('button_text') + '">Buy</em></span>';
  }
  return '';
}

export function valueText(t, item) {
  const s = item.settings;
  if (M.isPx(t)) return s.px + ' px';
  if (t === 'color') return colorText(s);
  if (t === 'font') return fontText(s);
  if (t === 'items_per_row') return SCREENS.map(([k]) => s.sizes[k].items).join('/') + (s.rules.length ? ' +' + s.rules.length : '');
  return '';
}

/* ---------------------------------------------------------------- styles */
function btn(v, text, hover, cls) {
  const st = '--b-bg:' + v.background + ';--b-bgh:' + v.background_hover + ';--b-tx:' + v.text + ';--b-txh:' + v.text_hover + ';--b-bd:' + v.border + ';--b-bdh:' + v.border_hover + ';' +
    v.font + ';font-size:' + Math.min(v.size, 16) + 'px;padding:' + (PAD[v.padding] || PAD.regular) + ';border-radius:' + RADIUS[v.corners] + 'px;text-transform:' + (v.case === 'upper' ? 'uppercase' : 'none');
  return '<span class="ss-btn' + (hover ? ' is-hover' : '') + (cls ? ' ' + cls : '') + '" style="' + attr(st) + '">' + esc(text) + '</span>';
}
function chip(v) {
  const text = v.shows === 'percent' ? '-10%' : (v.word || 'New');
  return '<span class="ss-label" style="' + attr('background:' + v.background + ';color:' + v.text + ';font-size:' + Math.min(v.size, 14) + 'px;border-radius:' + Math.min(RADIUS[v.corners], 99) + 'px') + '">' + esc(text) + '</span>';
}
const lines = (a, b) => '<span class="ss-row__lines"><i style="background:' + attr(a) + '"></i><i style="background:' + attr(b) + '"></i></span>';
const subStyle = (t, item) => (item ? M.sampleValues(t, item) : null);

const STYLE_ROW = {
  button: (v) => '<span class="ss-row ss-row--btn">' + btn(Object.assign({}, v, { padding: 'small' }), 'Buy now') + '</span>',
  label: (v) => '<span class="ss-row ss-row--label">' + chip(v) + '</span>',
  title: (v) => '<span class="ss-row ss-row--title"><span class="ss-title' + (v.align === 'center' ? ' ss-title--center' : '') + '"><h4 style="' + attr(v.font + ';font-size:' + Math.min(v.size, 20) + 'px;color:' + v.color + ';text-transform:' + (v.case === 'upper' ? 'uppercase' : 'none')) + '">Best sellers</h4>' +
    (v.line === 'none' ? '' : '<span class="ss-title__line ss-title__line--' + v.line + '" style="background:' + attr(v.line_color) + '"></span>') + '</span></span>',
  tabs: (v) => '<span class="ss-row ss-row--tabs"><span class="ss-tabs ss-tabs--s' + (v.shape === 'pill' ? ' ss-tabs--pill' : '') + (v.align === 'center' ? ' ss-tabs--center' : '') + '" style="' + attr('--t-c:' + v.color + ';--t-a:' + v.color_active + ';--t-m:' + v.mark + ';' + v.font + ';font-size:' + Math.min(v.size, 13) + 'px') + '">' +
    '<span class="ss-tab" aria-selected="true">New</span><span class="ss-tab">Sale</span><span class="ss-tab">Top</span></span></span>',
  carousel: (v) => '<span class="ss-row ss-row--car">' + (v.arrows ? '<b class="ss-arr ss-arr--' + esc(v.arrow_style) + '">' + icon('left') + '</b>' : '') + '<span class="ss-row__slides"><i></i><i></i><i></i></span>' + (v.arrows ? '<b class="ss-arr ss-arr--' + esc(v.arrow_style) + '">' + icon('right') + '</b>' : '') + '</span>',
  menu: (v) => '<span class="ss-row ss-row--menu" style="' + attr('--m-bar:' + v.bar + ';--m-c:' + v.color + ';--m-a:' + v.color_active + ';' + v.font + ';font-size:' + Math.min(v.size, 12) + 'px;gap:' + Math.min(v.gap, 12) + 'px;text-transform:' + (v.case === 'upper' ? 'uppercase' : 'none')) + '"><b>Home</b><span>Shop</span><span>Sale</span></span>',
  form_field: (v) => '<span class="ss-row ss-row--field" style="' + attr('--f-h:26px;--f-bd:' + v.border + ';--f-r:' + Math.min(RADIUS[v.corners], 13) + 'px;--f-bg:' + v.background + ';--f-tx:' + v.text + ';font-size:12px') + '"><span class="ss-in">juan@example.com</span></span>',
  info_block: (v) => {
    const title = subStyle('title', v.title);
    return '<span class="ss-row ss-row--info">' + (v.icon_position !== 'none' ? '<span style="color:' + attr(v.icon_color) + '">' + icon('truck') + '</span>' : '') + lines(title ? title.color : M.R.role('text'), v.text_color) + '</span>';
  },
  product_grid: (v) => '<span class="ss-row ss-row--card ss-card--' + esc(v.card) + '" style="' + attr('--c-radius:' + Math.min(RADIUS[v.corners], 12) + 'px;--c-photo:' + v.photo_background + ';--c-line:' + v.border) + '">' +
    '<span class="ss-row__photo" style="aspect-ratio:' + ({ square: '1 / 1', portrait: '4 / 5', tall: '2 / 3', landscape: '4 / 3' }[v.ratio] || '1 / 1') + '"></span>' + lines(v.name_color, v.price_color) + '</span>',
  product_list: (v) => '<span class="ss-row ss-row--plist">' + [0, 1].map(() => '<span class="ss-row__pl"><i style="background:' + attr(M.R.role('card')) + '"></i>' + lines(M.R.role('text'), v.price_color) + '</span>').join('') + '</span>',
  product_page: (v) => '<span class="ss-row ss-row--pp"><span class="ss-row__ppg ss-row__ppg--' + esc(v.gallery) + '">' + [0, 1, 2].map(() => '<i style="background:' + attr(M.R.role('card')) + '"></i>').join('') + '</span>' +
    '<span class="ss-row__lines"><i style="background:' + attr(M.R.role('text')) + '"></i><i style="background:' + attr(M.R.role('accent')) + '"></i><i style="background:' + attr(M.R.role('button')) + ';height:8px"></i></span></span>',
  post_grid: (v) => '<span class="ss-row ss-row--pgrid">' + [0, 1, 2].map(() => '<span class="ss-row__pg' + (v.card === 'bordered' ? ' is-bd' : v.card === 'panel' ? ' is-panel' : '') + '">' +
    (v.image_position === 'none' ? '' : '<i style="background:' + attr(M.R.role('card')) + '"></i>') + '<b style="background:' + attr(v.title_color) + '"></b><b style="background:' + attr(M.R.role('lines')) + '"></b></span>').join('') + '</span>',
  post_list: (v) => '<span class="ss-row ss-row--plist">' + [0, 1].map(() => '<span class="ss-row__pl">' + (v.image_side === 'none' ? '' : '<i style="background:' + attr(M.R.role('card')) + '"></i>') + lines(v.title_color, M.R.role('lines')) + '</span>').join('') + '</span>',
};

/** The sample in a list row. */
export function rowSample(t, item) {
  if (M.isStyle(t)) return (STYLE_ROW[t] || (() => ''))(M.sampleValues(t, item));
  return variable(t, item.settings, false);
}

/* ---------------------------------------------------------------- editor top */
export function hasSample(t) { return t !== 'product_page'; }

export function editorSample(t, item) {
  const s = item.settings;
  const box = (inner, cls) => '<div class="xp-ed__sample' + (cls ? ' ' + cls : '') + '">' + inner + '</div>';
  if (t === 'color') return box('<div class="xs-big"><div class="xs-big__fill" style="background:' + attr(colorCss(s)) + '"><b style="color:' + attr(contrast({ hex: '#FFFFFF', opacity: 100 }, s) > 3 ? '#FFFFFF' : '#000000') + '">' + esc(colorText(s)) + '</b></div></div>');
  if (t === 'font') {
    ensureFont(s);
    return box('<div class="xs-spec" style="' + attr(fontStyle(s)) + '"><p class="xs-spec__l">The quick brown fox jumps over the lazy dog</p><p class="xs-spec__s">ABCDEFGHIJKLMNOPQRSTUVWXYZ<br>abcdefghijklmnopqrstuvwxyz 0123456789 ₱1,299.00</p></div>');
  }
  if (t === 'font_size') return box('<div class="xs-type"><p style="font-size:' + Math.min(+s.px || 0, 120) + 'px;' + attr(M.R.defaultFont()) + '">The quick brown fox</p></div><p class="xs-read"><b>' + esc(s.px) + '</b> px</p>');
  if (t === 'spacing') {
    const g = Math.min(+s.px || 0, 120);
    return box('<div class="xs-space"><div class="xs-space__row" style="gap:' + g + 'px"><span></span><span></span><span></span></div><div class="xs-space__col" style="gap:' + g + 'px"><span></span><span></span></div></div><p class="xs-read"><b>' + esc(s.px) + '</b> px</p>');
  }
  if (t === 'breakpoint') return box(ruler(item), 'xs-ruler-box');
  if (t === 'items_per_row') return box(itemsSample(s));
  if (t === 'color_scheme') return box(schemeSample(s), 'xs-scheme-box') + checksHTML(s);
  if (t === 'button') {
    const v = M.sampleValues(t, item);
    return box('<div class="ss-btns' + (v.full_width ? ' is-full' : '') + '"><div><span class="ss-cap">Normal</span>' + btn(v, 'Add to cart', false, v.full_width ? 'is-full' : '') + '</div><div><span class="ss-cap">Hover</span>' + btn(v, 'Add to cart', true, v.full_width ? 'is-full' : '') + '</div></div>', 'xs-style-box');
  }
  if (M.isStyle(t) && hasSample(t)) return box('<div class="xs-style-big">' + rowSample(t, item) + '</div>', 'xs-style-box');
  return '';
}

function ruler(item) {
  const marks = M.list('breakpoint').map((b) => (b.id === item.id ? Object.assign({}, b, { settings: item.settings, name: item.name || b.name }) : b));
  if (!item.id) marks.push({ id: 0, name: item.name || 'New', settings: item.settings });
  marks.sort((a, b) => a.settings.px - b.settings.px);
  const max = Math.max(1920, ...marks.map((b) => (+b.settings.px || 0) + 120));
  const pos = (x) => Math.min(100, ((+x || 0) / max) * 100);
  const on = item.id || 0;
  return '<div class="xp-ruler" aria-hidden="true"><div class="xp-ruler__track">' +
    marks.map((m) => '<span class="xp-ruler__mark' + (m.id === on ? ' is-on' : '') + '" style="left:' + pos(m.settings.px) + '%"><span class="xp-ruler__label">' + esc(m.name) + ' <b>' + esc(m.settings.px) + '</b></span></span>').join('') +
    '</div><div class="xp-ruler__scale">' + [0, 480, 960, 1440, 1920].filter((x) => x <= max).map((x) => '<span style="left:' + pos(x) + '%">' + x + '</span>').join('') + '</div></div>';
}

function itemsSample(s) {
  const gap = (ref) => +((M.pick('spacing', ref === M.INHERIT ? null : ref) || { settings: { px: 0 } }).settings.px);
  return '<div class="xs-rows">' + SCREENS.map(([k, ic]) => {
    const n = Math.max(1, Math.min(12, +s.sizes[k].items || 1));
    const g = Math.min(gap(s.sizes[k].spacing), 24);
    return '<div class="xs-rows__r">' + icon(ic) + '<span class="xs-rows__grid" style="gap:' + g / 2 + 'px;grid-template-columns:repeat(' + n + ', minmax(0, 1fr))">' + Array.from({ length: n }, () => '<i></i>').join('') + '</span><b>' + n + '</b></div>';
  }).join('') + '</div>';
}

function schemeSample(s) {
  const c = (k) => attr(colorCss((M.pick('color', s[k]) || {}).settings));
  return '<div class="xs-scheme" style="background:' + c('background') + ';color:' + c('text') + '"><div><p class="xs-scheme__h">New arrivals</p><p class="xs-scheme__p" style="color:' + c('secondary_text') + '">Fresh stock every week</p>' +
    '<span class="xs-scheme__btn" style="background:' + c('button') + ';color:' + c('button_text') + '">Shop now</span></div>' +
    '<div class="xs-scheme__card" style="background:' + c('card') + ';border-color:' + c('lines') + '"><span class="xs-scheme__tag" style="background:' + c('accent') + ';color:' + c('text_on_accent') + '">New</span><p>Demo product</p><p style="color:' + c('accent') + ';font-weight:700">₱1,299</p></div></div>';
}

/** The readability check of a scheme: six pairs and their contrast. */
export function checks(s) {
  const c = (k) => (M.pick('color', s[k]) || { settings: { hex: '#000000', opacity: 100 } }).settings;
  return [['text', 'background', 'Text on background', 4.5], ['secondary_text', 'background', 'Secondary text on background', 4.5], ['accent', 'background', 'Accent on background', 3],
    ['text_on_accent', 'accent', 'Text on accent', 4.5], ['button_text', 'button', 'Button text on button', 4.5], ['text', 'card', 'Text on card', 4.5]]
    .map(([f, b, label, min]) => { const r = contrast(c(f), c(b)); return { label, r, min, ok: r >= min, f: c(f), b: c(b) }; });
}
function checksHTML(s) {
  const list = checks(s), bad = list.filter((x) => !x.ok).length;
  return '<section class="xp-checks" aria-label="Readability"><div class="xp-checks__head"><span class="xp-ed__h">Readability</span>' +
    '<span class="badge badge--' + (bad ? 'warn' : 'good') + '">' + (bad ? bad + ' hard to read' : 'Readable') + '</span></div><ul>' +
    list.map((x) => '<li><span class="xp-checks__pair" style="' + attr('background:' + colorCss(x.b) + ';color:' + colorCss(x.f)) + '">Aa</span><span class="xp-checks__label">' + esc(x.label) + '</span>' +
      '<span class="xp-checks__r mono">' + x.r.toFixed(1) + '</span><span class="badge badge--' + (x.ok ? 'good' : 'bad') + '">' + (x.ok ? 'Pass' : 'Low') + '</span></li>').join('') + '</ul></section>';
}

/** A small lead for a picker: a swatch, "Aa" in the font, a number, or the style's row sample. */
export function lead(kind, item) {
  if (!item) return '';
  const s = item.settings;
  if (kind === 'color') return '<span class="xs-sw xs-sw--s"><span style="background:' + attr(colorCss(s)) + '"></span></span>';
  if (kind === 'font') { ensureFont(s); return '<span class="xs-lead" style="' + attr(fontStyle(s)) + '">Aa</span>'; }
  if (M.isPx(kind)) return '<span class="xs-lead xs-lead--num">' + esc(s.px) + '</span>';
  if (kind === 'items_per_row') return '<span class="xs-lead xs-lead--num">' + SCREENS.map(([k]) => s.sizes[k].items).join('/') + '</span>';
  if (kind === 'color_scheme') return variable(kind, s, false);
  return '<span class="xs-lead xs-lead--style">' + rowSample(kind, item) + '</span>';
}
export const roleLead = (role) => '<span class="xs-sw xs-sw--s"><span style="background:' + attr(M.R.role(role)) + '"></span></span>';
