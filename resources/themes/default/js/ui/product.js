import { $, $$, reduceMotion } from './util.js';
import { busy, isBusy } from './busy.js';

/** Product page: the gallery, the details tabs and the buy bar on phones. */
export function initProduct() {
  const g = $('[data-gallery]');
  if (g) {
    const track = $('[data-track]', g);
    const thumbs = $$('[data-thumb]', g);
    const dots = $$('.g-dots i', g);
    const mark = (n) => {
      thumbs.forEach((t, k) => t.toggleAttribute('aria-current', k === n));
      dots.forEach((d, k) => d.classList.toggle('on', k === n));
    };
    const show = (n) => {
      track.scrollTo({ left: n * track.clientWidth, behavior: reduceMotion() ? 'auto' : 'smooth' });
      mark(n);
    };
    thumbs.forEach((t) => t.addEventListener('click', () => show(+t.dataset.thumb)));
    let st;
    track?.addEventListener('scroll', () => {
      clearTimeout(st);
      st = setTimeout(() => mark(Math.round(track.scrollLeft / track.clientWidth)), 60);
    }, { passive: true });
    // A variant with its own picture brings it into view.
    addEventListener('variant-image', (e) => {
      const i = $$('img', track).findIndex((img) => img.dataset.path === e.detail);
      if (i >= 0) show(i);
    });
  }

  const tabs = $$('.tabs [role="tab"]');
  const select = (t) => tabs.forEach((x) => {
    const on = x === t;
    x.setAttribute('aria-selected', on ? 'true' : 'false');
    x.tabIndex = on ? 0 : -1;
    const panel = document.getElementById(x.getAttribute('aria-controls'));
    if (panel) panel.hidden = !on;
  });
  tabs.forEach((t, k) => {
    t.addEventListener('click', () => select(t));
    t.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const n = tabs[(k + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
      select(n);
      n.focus();
    });
  });
  const reviewsTab = $('#t-reviews');
  $$('a[href="#reviews"]').forEach((a) => a.addEventListener('click', () => { if (reviewsTab) select(reviewsTab); }));
  if (location.hash === '#reviews' && reviewsTab) select(reviewsTab);

  // Star spread bars take their width from the markup.
  $$('.rv-bars [data-width]').forEach((bar) => { bar.style.width = `${Math.max(0, Math.min(100, +bar.dataset.width || 0))}%`; });

  // Further pages of reviews, from core's reviews endpoint.
  const more = $('[data-more-reviews]');
  const list = $('[data-review-list]');
  if (more && list) {
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const stars = (n) => [1, 2, 3, 4, 5].map((i) => `<svg class="i${i > n ? ' off' : ''}" aria-hidden="true"><use href="#i-star"/></svg>`).join('');
    more.addEventListener('click', async () => {
      // Busy rather than disabled, so the pressed button keeps focus.
      if (isBusy(more)) return;
      busy(more, true);
      try {
        const res = await fetch(more.dataset.moreReviews, { headers: { Accept: 'application/json' } });
        const json = await res.json();
        (json.data?.reviews || []).forEach((r) => {
          const li = document.createElement('li');
          li.innerHTML = `<div class="rv-head"><span class="av" aria-hidden="true">${esc((r.name || '?').charAt(0).toUpperCase())}</span>`
            + `<span><b>${esc(r.name)}</b><small>${esc(r.date_label || '')}${r.verified ? ' · Verified purchase' : ''}</small></span>`
            + `<span class="stars sm" aria-label="${+r.rating} out of 5">${stars(+r.rating)}</span></div>`
            + (r.title ? `<p class="rv-title">${esc(r.title)}</p>` : '')
            + (r.body ? `<p>${esc(r.body)}</p>` : '');
          list.append(li);
        });
        const next = json.data?.next_page_url;
        if (next) more.dataset.moreReviews = next; else more.hidden = true;
      } catch {
        // Left as it was, to be pressed again.
      } finally {
        busy(more, false);
      }
    });
  }

  const sticky = $('[data-sticky-buy]');
  const buy = $('#buy');
  if (sticky && buy) {
    let shown = false;
    const check = () => {
      const show = buy.getBoundingClientRect().bottom < 0;
      if (show === shown) return;
      shown = show;
      sticky.classList.toggle('is-on', show);
      sticky.setAttribute('aria-hidden', show ? 'false' : 'true');
      $$('button, a', sticky).forEach((b) => { b.tabIndex = show ? 0 : -1; });
    };
    addEventListener('scroll', check, { passive: true });
    check();
    $('button', sticky)?.addEventListener('click', () => buy.scrollIntoView({ behavior: reduceMotion() ? 'auto' : 'smooth', block: 'center' }));
  }
}
