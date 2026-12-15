import { $, $$, send } from './util.js';

let toastTimer;

/** The small note in the corner after something is added. */
export function toast({ title, text = '', image = '', error = false }) {
  const el = $('[data-toast]');
  if (!el) return;
  const img = $('img', el);
  img.hidden = !image;
  if (image) img.src = image;
  $('[data-toast-title]', el).textContent = title;
  $('[data-toast-text]', el).textContent = text;
  $('[data-toast-link]', el).hidden = error;
  el.classList.toggle('is-error', error);
  el.classList.add('is-on');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('is-on'), error ? 4000 : 2800);
}

function setCount(selector, count) {
  $$(selector).forEach((c) => {
    const n = Math.max(0, parseInt(count, 10) || 0);
    c.textContent = n;
    c.hidden = n < 1;
    c.classList.remove('bump');
    void c.offsetWidth;
    c.classList.add('bump');
  });
}

/** Header counts follow every change, wherever it was made. */
export function initCart() {
  addEventListener('cart-updated', (e) => {
    if (e.detail && e.detail.count !== undefined) setCount('[data-cart-count]', e.detail.count);
  });
  addEventListener('wishlist-updated', (e) => {
    if (e.detail && e.detail.count !== undefined) setCount('[data-wish-count]', e.detail.count);
  });
  // The product page's own buying panel shows the toast too.
  addEventListener('cart-added', (e) => toast({ title: 'Added to cart', text: e.detail?.name || '', image: e.detail?.image || '' }));

  // Quick add from a product card: products without variants only.
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-add]');
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    try {
      const { ok, data } = await send('/cart/add', 'POST', { product_id: Number(btn.dataset.add), quantity: 1 });
      if (ok && data.success) {
        window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: data.count, subtotal: data.subtotal } }));
        btn.classList.add('is-added');
        setTimeout(() => btn.classList.remove('is-added'), 1400);
        toast({ title: 'Added to cart', text: btn.dataset.name || '', image: btn.dataset.img || '' });
      } else {
        toast({ title: 'Could not add it', text: data.message || 'Please try again.', error: true });
      }
    } catch {
      toast({ title: 'Could not add it', text: 'Please check your connection and try again.', error: true });
    } finally {
      btn.disabled = false;
    }
  });
}
