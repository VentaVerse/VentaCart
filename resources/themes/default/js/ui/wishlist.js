import { $$, send } from './util.js';

/** Heart buttons on cards and the product page: [data-wish] holds the product id. */
export function initWishlist() {
  const mark = (id, on) => $$(`[data-wish="${id}"]`).forEach((b) => b.setAttribute('aria-pressed', on ? 'true' : 'false'));
  const ids = new Set((window.__wishlist || []).map(Number));
  ids.forEach((id) => mark(id, true));

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-wish]');
    if (!btn || btn.dataset.busy) return;
    e.preventDefault();
    const id = Number(btn.dataset.wish);
    const adding = btn.getAttribute('aria-pressed') !== 'true';
    btn.dataset.busy = '1';
    mark(id, adding);
    try {
      const { ok, data } = await send(adding ? '/wishlist/items' : `/wishlist/items/${id}`, adding ? 'POST' : 'DELETE', adding ? { product_id: id } : null);
      if (!ok) { mark(id, !adding); return; }
      mark(id, !!data.in);
      data.in ? ids.add(id) : ids.delete(id);
      window.__wishlist = [...ids];
      window.dispatchEvent(new CustomEvent('wishlist-updated', { detail: { productId: id, in: !!data.in, count: data.count } }));
      if (!data.in && btn.closest('[data-wishlist-page]')) btn.closest('.card')?.remove();
    } catch {
      mark(id, !adding);
    } finally {
      delete btn.dataset.busy;
    }
  });
}
