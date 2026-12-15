/* The editor's settings area, in one place so its arrangement can change without touching the
   pages that use it: one column of groups, each a collapsible section with a heading, and in each
   group one row per setting, its label beside its control. A group folded stays folded while the
   page is open. */
import { esc, icon } from './util.js';

const folded = new Set();

/** The whole area. */
export const area = (groups) => '<div class="xf">' + groups.filter(Boolean).join('') + '</div>';

/** One group; key names it among the editor's groups (folded groups are remembered by it). */
export function group(key, title, rows) {
  const body = [].concat(rows).filter(Boolean).join('');
  if (!body) return '';
  return '<details class="xf-group" data-group="' + esc(key) + '"' + (folded.has(key) ? '' : ' open') + '>' +
    '<summary class="xf-group__head"><h3 class="xf-group__title">' + esc(title) + '</h3>' + icon('down', 'xf-group__chev') + '</summary>' +
    '<div class="xf-group__body">' + body + '</div></details>';
}

/**
 * One setting: label, control and its error line. opts.for names the control the label is for
 * (otherwise the label names a group of controls); opts.wide puts the control under the label;
 * opts.error is the current message.
 */
export function row(key, label, control, opts) {
  opts = opts || {};
  const id = 'xf-l-' + String(key).replace(/[^a-z0-9]/gi, '-');
  const lab = label == null ? '' : opts.for
    ? '<label class="xf-row__label" for="' + esc(opts.for) + '">' + esc(label) + '</label>'
    : '<span class="xf-row__label" id="' + id + '">' + esc(label) + '</span>';
  return '<div class="xf-row' + (opts.wide ? ' xf-row--wide' : '') + (label == null ? ' xf-row--bare' : '') + '" data-f="' + esc(key) + '"' + (!opts.for && label != null ? ' role="group" aria-labelledby="' + id + '"' : '') + '>' +
    lab + '<div class="xf-row__control">' + control + errorLine(key, opts.error) + '</div></div>';
}

export const errorLine = (key, msg) => '<p class="field__error xf-error"' + (msg ? '' : ' hidden') + ' data-err="' + esc(key) + '">' + icon('alert') + '<span>' + esc(msg || '') + '</span></p>';

/** Keeps a group folded or open across redraws of the editor. */
export function bindArea(el) {
  el.addEventListener('toggle', (e) => {
    const g = e.target.closest && e.target.closest('.xf-group');
    if (!g || e.target !== g) return;
    if (g.open) folded.delete(g.dataset.group); else folded.add(g.dataset.group);
  }, true);
}
