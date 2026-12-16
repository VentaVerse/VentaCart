import { $, $$ } from './util.js';

/** Filters drawer on phones and tablets; sort and filter choices apply at once. */
export function initListing() {
  const filters = $('#filters');
  if (!filters) return;
  const form = filters.closest('form') || $('[data-listing-form]');
  const open = () => { document.body.classList.add('filters-open', 'lock'); $('.filters-head .icon-btn', filters)?.focus(); };
  const close = () => document.body.classList.remove('filters-open', 'lock');
  $$('[data-open-filters]').forEach((b) => b.addEventListener('click', open));
  $$('[data-close-filters]').forEach((b) => b.addEventListener('click', close));
  addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });

  const desktop = matchMedia('(min-width: 1181px)');
  $$('input[type="checkbox"]', filters).forEach((c) => c.addEventListener('change', () => {
    // On a desktop a tick applies at once; in the drawer the shopper presses Show results.
    if (desktop.matches && form) form.requestSubmit();
  }));
  $$('[data-sort]').forEach((s) => s.addEventListener('change', () => s.form?.requestSubmit()));
}
