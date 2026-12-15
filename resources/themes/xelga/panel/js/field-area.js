/* The editor's settings area, in one place so every page arranges its settings the same way:
   one column, a compact row per setting (label left, control right, a thin line between), the
   rows grouped under headings that fold. The first group starts open; a group opened or folded
   stays that way on that page in this browser. */
import { esc, icon } from './util.js';

const KEY = 'xelga-panel.groups';
let saved = {};
try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }
const keep = () => { try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) { /* not kept; the area still works */ } };
const FIRST = '\u0000first\u0000';

/** The whole area: ungrouped rows (Name) and groups, in order. */
export function area(parts) {
  let first = true;
  const html = parts.filter(Boolean).join('').split(FIRST).map((chunk, i, all) => {
    if (i === all.length - 1) return chunk;
    const open = first ? ' is-open' : '';
    first = false;
    return chunk + open;
  }).join('');
  return '<div class="xf">' + html + '</div>';
}

/** One group; key names it on its page (e.g. "button:Colors"). */
export function group(key, title, rows) {
  const body = [].concat(rows).filter(Boolean).join('');
  if (!body) return '';
  const state = saved[key] === true ? ' is-open' : saved[key] === false ? '' : FIRST;
  const id = 'xf-g-' + String(key).replace(/[^a-z0-9]/gi, '-');
  return '<section class="xf-group' + state + '" data-group="' + esc(key) + '">' +
    '<h3 class="xf-group__title"><button type="button" class="xf-group__head" aria-controls="' + id + '" data-fold><span>' + esc(title) + '</span>' + icon('down', 'xf-group__chev') + '</button></h3>' +
    '<div class="xf-group__body" id="' + id + '">' + body + '</div></section>';
}

/**
 * One setting: label, control and its error line. opts.for names the control the label is for
 * (otherwise the label names a group of controls); opts.error is the current message.
 */
export function row(key, label, control, opts) {
  opts = opts || {};
  const id = 'xf-l-' + String(key).replace(/[^a-z0-9]/gi, '-');
  const lab = label == null ? '' : opts.for
    ? '<label class="xf-row__label" for="' + esc(opts.for) + '">' + esc(label) + '</label>'
    : '<span class="xf-row__label" id="' + id + '">' + esc(label) + '</span>';
  return '<div class="xf-row' + (label == null ? ' xf-row--bare' : '') + '" data-f="' + esc(key) + '"' + (!opts.for && label != null ? ' role="group" aria-labelledby="' + id + '"' : '') + '>' +
    lab + '<div class="xf-row__control">' + control + errorLine(key, opts.error) + '</div></div>';
}

export const errorLine = (key, msg) => '<p class="field__error xf-error"' + (msg ? '' : ' hidden') + ' data-err="' + esc(key) + '">' + icon('alert') + '<span>' + esc(msg || '') + '</span></p>';

/** Folding: sets aria-expanded on the drawn groups and remembers each choice. */
export function bindArea(el) {
  el.querySelectorAll('.xf-group').forEach((g) => g.querySelector('[data-fold]').setAttribute('aria-expanded', String(g.classList.contains('is-open'))));
  el.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fold]');
    if (!b) return;
    const g = b.closest('.xf-group');
    const open = g.classList.toggle('is-open');
    b.setAttribute('aria-expanded', String(open));
    saved[g.dataset.group] = open;
    keep();
  });
}
