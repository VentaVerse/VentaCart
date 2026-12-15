/* The only visual in the panel: a small color square beside a color (color lists, color pickers,
   scheme roles). Everything else is shown by name; the real look is checked on the store. The
   color scheme editor also lists its readability check, in words. */
import { esc, colorCss, colorText, fontText, contrast } from './util.js';
import * as M from './model.js';

const SCREENS = ['desktop', 'laptop', 'tablet', 'phone'];
const square = (settings) => '<span class="xs-sw xs-sw--s"><span style="background:' + esc(colorCss(settings)) + '"></span></span>';

/** A short description of a variable's value, for picker menus and search. */
export function valueText(t, item) {
  const s = item.settings;
  if (M.isPx(t)) return s.px + ' px';
  if (t === 'color') return colorText(s);
  if (t === 'font') return fontText(s);
  if (t === 'items_per_row') return SCREENS.map((k) => s.sizes[k].items).join('/') + (s.rules.length ? ' +' + s.rules.length : '');
  return '';
}

/** The square in a list row: colors only. */
export function rowSample(t, item) { return t === 'color' ? square(item.settings) : ''; }

/** Only the color scheme editor has something above its fields: the readability check. */
export function hasSample(t) { return t === 'color_scheme'; }
export function editorSample(t, item) { return t === 'color_scheme' ? checksHTML(item.settings) : ''; }

/** The readability check of a scheme: six pairs and their contrast. */
export function checks(s) {
  const c = (k) => (M.pick('color', s[k]) || { settings: { hex: '#000000', opacity: 100 } }).settings;
  return [['text', 'background', 'Text on background', 4.5], ['secondary_text', 'background', 'Secondary text on background', 4.5], ['accent', 'background', 'Accent on background', 3],
    ['text_on_accent', 'accent', 'Text on accent', 4.5], ['button_text', 'button', 'Button text on button', 4.5], ['text', 'card', 'Text on card', 4.5]]
    .map(([f, b, label, min]) => { const r = contrast(c(f), c(b)); return { label, r, ok: r >= min }; });
}
function checksHTML(s) {
  const list = checks(s), bad = list.filter((x) => !x.ok).length;
  return '<section class="xp-checks" aria-label="Readability"><div class="xp-checks__head"><span class="xp-ed__h">Readability</span>' +
    '<span class="badge badge--' + (bad ? 'warn' : 'good') + '">' + (bad ? bad + ' hard to read' : 'Readable') + '</span></div><ul>' +
    list.map((x) => '<li><span class="xp-checks__label">' + esc(x.label) + '</span><span class="xp-checks__r mono">' + x.r.toFixed(1) + '</span>' +
      '<span class="badge badge--' + (x.ok ? 'good' : 'bad') + '">' + (x.ok ? 'Pass' : 'Low') + '</span></li>').join('') + '</ul></section>';
}

/** A picker's lead: the color square for colors, nothing for anything else. */
export function lead(kind, item) { return kind === 'color' && item ? square(item.settings) : ''; }
export const roleLead = (role) => '<span class="xs-sw xs-sw--s"><span style="background:' + esc(M.R.role(role)) + '"></span></span>';
