import { $, $$ } from './util.js';
import { add, added, notify, refresh } from '../cart/store.js';

const MESSAGE_MS = 5000;

function setCount(selector, count, bump = true) {
  const n = Math.max(0, parseInt(count, 10) || 0);
  $$(selector).forEach((c) => {
    const before = c.textContent.trim();
    c.textContent = n;
    c.hidden = n < 1;
    if (!bump || before === String(n)) return;
    c.classList.remove('bump');
    void c.offsetWidth;
    c.classList.add('bump');
  });
}

/** The small box under the cart icon: errors and short notes about the cart. */
function initMessage() {
  const box = $('[data-cart-pop]');
  const alert = $('[data-cart-alert]');
  if (!box) return;
  let timer = 0;
  let held = false;
  let returnTo = null;

  const arm = () => {
    clearTimeout(timer);
    if (!held) timer = setTimeout(hide, MESSAGE_MS);
  };

  function hide() {
    clearTimeout(timer);
    if (!box.classList.contains('is-on')) return;
    const hadFocus = box.contains(document.activeElement);
    box.classList.remove('is-on');
    setTimeout(() => { if (!box.classList.contains('is-on')) box.hidden = true; }, 200);
    if (hadFocus) {
      const back = returnTo && document.contains(returnTo) ? returnTo : $('[data-cart-icon]');
      back?.focus();
    }
    returnTo = null;
  }

  addEventListener('cart-message', (e) => {
    const { title = '', text = '', opener = null } = e.detail || {};
    $('[data-cart-pop-title]', box).textContent = title;
    const small = $('[data-cart-pop-text]', box);
    small.textContent = text;
    small.hidden = !text;
    returnTo = opener;
    box.hidden = false;
    void box.offsetWidth;
    box.classList.add('is-on');
    held = box.matches(':hover') || box.contains(document.activeElement);
    arm();
    if (alert) {
      alert.textContent = '';
      setTimeout(() => { alert.textContent = text ? `${title} ${text}` : title; }, 60);
    }
  });

  box.addEventListener('mouseenter', () => { held = true; clearTimeout(timer); });
  box.addEventListener('mouseleave', () => { held = box.contains(document.activeElement); arm(); });
  box.addEventListener('focusin', () => { held = true; clearTimeout(timer); });
  box.addEventListener('focusout', (e) => { if (!box.contains(e.relatedTarget)) { held = box.matches(':hover'); arm(); } });
  box.addEventListener('click', (e) => { if (e.target.closest('[data-cart-pop-close]')) hide(); });
  box.addEventListener('keydown', (e) => { if (e.key === 'Escape') { e.preventDefault(); hide(); } });
  document.addEventListener('pointerdown', (e) => {
    if (box.classList.contains('is-on') && !box.contains(e.target) && !e.target.closest('[data-add], .btn-buy')) hide();
  });
  addEventListener('cart-panel-open', hide);
  addEventListener('cart-added', hide);
}

/** A button that is waiting for one or more answers. */
function busy(btn, on) {
  const n = Math.max(0, (Number(btn.dataset.pending) || 0) + (on ? 1 : -1));
  btn.dataset.pending = String(n);
  btn.classList.toggle('is-busy', n > 0);
  if (n > 0) btn.setAttribute('aria-busy', 'true');
  else btn.removeAttribute('aria-busy');
}

/** Header counts follow every change, wherever it was made. */
export function initCart() {
  addEventListener('cart-updated', (e) => {
    if (e.detail && e.detail.count !== undefined) setCount('[data-cart-count]', e.detail.count, !e.detail.silent);
  });
  addEventListener('wishlist-updated', (e) => {
    if (e.detail && e.detail.count !== undefined) setCount('[data-wish-count]', e.detail.count);
  });
  initMessage();

  // The cart icon opens the cart panel where the page has one; it stays a
  // link on the cart and checkout pages, without script, and for a new tab.
  document.addEventListener('click', (e) => {
    const icon = e.target.closest('[data-cart-icon]');
    if (!icon || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (!$('[data-cart-panel][data-ready]')) return;
    e.preventDefault();
    window.dispatchEvent(new CustomEvent('cart-panel-open', { detail: { opener: icon } }));
  });

  // Quick add from a product card: products without variants only. Two
  // quick presses add two.
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('button[data-add]');
    if (!btn || btn.disabled) return;
    busy(btn, true);
    const result = await add({ productId: btn.dataset.add, quantity: 1 });
    busy(btn, false);
    if (result.ok) {
      btn.classList.add('is-added');
      clearTimeout(Number(btn.dataset.addedTimer));
      btn.dataset.addedTimer = String(setTimeout(() => btn.classList.remove('is-added'), 1400));
      added(result.data, btn);
    } else {
      notify(result.message, btn.dataset.name || '', btn);
    }
  });

  // A page brought back from the browser's history, whole or from its
  // cache, shows the cart as it is now.
  addEventListener('pageshow', (e) => { if (e.persisted) refresh('history'); });
  if (performance.getEntriesByType?.('navigation')[0]?.type === 'back_forward') refresh('history');
}
