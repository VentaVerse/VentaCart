import { $, $$ } from './util.js';

/** Header shadow, keyboard dropdowns, the menu drawer and the currency picker. */
export function initHeader() {
  const hdr = $('[data-hdr]');
  if (hdr) {
    const onScroll = () => hdr.classList.toggle('is-stuck', scrollY > 8);
    addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  $$('.nav-item').forEach((item) => {
    item.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') { item.classList.remove('is-open'); $('.nav-link', item)?.focus(); }
    });
    item.addEventListener('focusin', () => item.classList.add('is-open'));
    item.addEventListener('focusout', (e) => { if (!item.contains(e.relatedTarget)) item.classList.remove('is-open'); });
  });

  const drawer = $('[data-drawer]');
  const burger = $('[data-open-menu]');
  if (drawer && burger) {
    const open = () => {
      drawer.classList.add('is-open');
      drawer.setAttribute('aria-hidden', 'false');
      burger.setAttribute('aria-expanded', 'true');
      document.body.classList.add('lock');
      $('[data-close-menu].icon-btn', drawer)?.focus();
    };
    const close = () => {
      if (!drawer.classList.contains('is-open')) return;
      drawer.classList.remove('is-open');
      drawer.setAttribute('aria-hidden', 'true');
      burger.setAttribute('aria-expanded', 'false');
      document.body.classList.remove('lock');
      burger.focus();
    };
    burger.addEventListener('click', open);
    // Another window (the cart panel) is opening.
    addEventListener('menu-close', close);
    $$('[data-close-menu]', drawer).forEach((b) => b.addEventListener('click', close));
    addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
  }

  $$('[data-currency]').forEach((select) => select.addEventListener('change', () => {
    if (!/^[A-Z]{3}$/.test(select.value)) return;
    document.cookie = `ventacart_currency=${select.value};path=/;max-age=31536000;samesite=lax`;
    location.reload();
  }));
}
