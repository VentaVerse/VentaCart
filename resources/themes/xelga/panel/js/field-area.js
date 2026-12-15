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
  if (opts.bare) {
    /* no visible label (the section heading already says it); screen readers still get one */
    const lid = 'xf-l-' + String(key).replace(/[^a-z0-9]/gi, '-');
    return '<div class="xf-row xf-row--bare" data-f="' + esc(key) + '" role="group" aria-labelledby="' + lid + '"><span class="sr-only" id="' + lid + '">' + esc(opts.bareLabel || label || '') + '</span>' +
      '<div class="xf-row__control">' + control + errorLine(key, opts.error) + '</div></div>';
  }
  const id = 'xf-l-' + String(key).replace(/[^a-z0-9]/gi, '-');
  const lab = label == null ? '' : opts.for
    ? '<label class="xf-row__label" for="' + esc(opts.for) + '">' + esc(label) + '</label>'
    : '<span class="xf-row__label" id="' + id + '">' + esc(label) + '</span>';
  return '<div class="xf-row' + (label == null ? ' xf-row--bare' : '') + '" data-f="' + esc(key) + '"' + (!opts.for && label != null ? ' role="group" aria-labelledby="' + id + '"' : '') + '>' +
    lab + '<div class="xf-row__control">' + control + errorLine(key, opts.error) + '</div></div>';
}

export const errorLine = (key, msg) => '<p class="field__error xf-error"' + (msg ? '' : ' hidden') + ' data-err="' + esc(key) + '">' + icon('alert') + '<span>' + esc(msg || '') + '</span></p>';

/**
 * A number with its unit and up and down buttons (no sliders anywhere): typing, the buttons and
 * the arrow keys all change it within min and max by step. attrs are extra attributes for the
 * input (the page's own data hooks); changes reach the page as input events.
 */
export function numberControl(id, value, unit, opts) {
  opts = opts || {};
  const min = opts.min == null ? '' : opts.min, max = opts.max == null ? '' : opts.max, step = opts.step || 1;
  return '<div class="xf-num" data-min="' + esc(min) + '" data-max="' + esc(max) + '" data-step="' + esc(step) + '">' +
    '<input class="input num xf-num__input" id="' + esc(id) + '" inputmode="numeric" autocomplete="off" value="' + esc(value) + '"' + (opts.label ? ' aria-label="' + esc(opts.label) + '"' : '') + (opts.attrs || '') + '>' +
    (unit ? '<span class="xf-num__unit" aria-hidden="true">' + esc(unit) + '</span>' : '') +
    '<span class="xf-num__btns"><button type="button" class="xf-num__btn" data-nudge="1" tabindex="-1" aria-label="More">' + icon('up') + '</button>' +
    '<button type="button" class="xf-num__btn" data-nudge="-1" tabindex="-1" aria-label="Less">' + icon('down') + '</button></span></div>';
}
function nudge(box, dir) {
  const input = box.querySelector('input');
  const step = +box.dataset.step || 1;
  const min = box.dataset.min === '' ? -Infinity : +box.dataset.min, max = box.dataset.max === '' ? Infinity : +box.dataset.max;
  const cur = Number(input.value);
  let next = Number.isFinite(cur) && input.value.trim() !== '' ? cur + dir * step : (dir > 0 ? (Number.isFinite(min) ? min : 0) : (Number.isFinite(max) ? max : 0));
  next = Math.max(min, Math.min(max, Math.round(next / step) * step));
  input.value = String(next);
  input.dispatchEvent(new Event('input', { bubbles: true }));
}

/** Folding (sets aria-expanded and remembers each choice) and the number controls' buttons and arrow keys. */
export function bindArea(el) {
  el.addEventListener('keydown', (e) => {
    if ((e.key !== 'ArrowUp' && e.key !== 'ArrowDown') || !e.target.matches('.xf-num__input')) return;
    e.preventDefault();
    nudge(e.target.closest('.xf-num'), e.key === 'ArrowUp' ? 1 : -1);
  });
  el.querySelectorAll('.xf-group').forEach((g) => g.querySelector('[data-fold]').setAttribute('aria-expanded', String(g.classList.contains('is-open'))));
  el.addEventListener('click', (e) => {
    const n = e.target.closest('[data-nudge]');
    if (n) { nudge(n.closest('.xf-num'), +n.dataset.nudge); return; }
    const b = e.target.closest('[data-fold]');
    if (!b) return;
    const g = b.closest('.xf-group');
    const open = g.classList.toggle('is-open');
    b.setAttribute('aria-expanded', String(open));
    saved[g.dataset.group] = open;
    keep();
  });
}
