import { $$ } from './util.js';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/** Product suggestions under the search box, from core's autocomplete. */
export function initSearch() {
  $$('[data-search]').forEach((form) => {
    const input = form.querySelector('input[name="q"]');
    const list = form.querySelector('.suggest');
    let timer;
    let controller;
    let active = -1;

    const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; };
    const links = () => [...list.querySelectorAll('a')];

    const run = async () => {
      const q = input.value.trim();
      if (q.length < 2) { close(); return; }
      controller?.abort();
      controller = new AbortController();
      try {
        const res = await fetch(`/search/autocomplete?q=${encodeURIComponent(q)}`, { signal: controller.signal, headers: { Accept: 'application/json' } });
        const items = res.ok ? await res.json() : [];
        const all = `${form.action}?q=${encodeURIComponent(q)}`;
        list.innerHTML = items.length
          ? items.map((p) => `<a href="${esc(p.url)}" role="option">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : ''}<span><b>${esc(p.name)}</b><small>${esc(window.money ? window.money(p.price) : p.price)}</small></span></a>`).join('')
            + `<a class="suggest-all" href="${esc(all)}" role="option">See all results</a>`
          : `<p class="suggest-none">No products match “${esc(q)}”.</p>`;
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
      } catch (e) {
        if (e.name !== 'AbortError') close();
      }
    };

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 220); });
    input.addEventListener('focus', () => { if (list.innerHTML && input.value.trim().length >= 2) { list.hidden = false; input.setAttribute('aria-expanded', 'true'); } });
    input.addEventListener('keydown', (e) => {
      const items = links();
      if (e.key === 'Escape') { close(); return; }
      if (!items.length || list.hidden) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((a, i) => a.classList.toggle('is-active', i === active));
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault();
        location.href = items[active].href;
      }
    });
    document.addEventListener('click', (e) => { if (!form.contains(e.target)) close(); });
  });
}
