import { $$, reduceMotion } from './util.js';

/** Banner sliders, product rows and brand logo rows. */
export function initHome() {
  $$('[data-slider]').forEach((el) => {
    const slides = $$('.slide', el);
    if (slides.length < 2) return;
    const dots = $$('[data-go]', el);
    let i = 0;
    let timer;
    const go = (n) => {
      i = (n + slides.length) % slides.length;
      slides.forEach((s, k) => {
        s.classList.toggle('is-on', k === i);
        s.setAttribute('aria-hidden', k === i ? 'false' : 'true');
        $$('a', s).forEach((a) => { a.tabIndex = k === i ? 0 : -1; });
      });
      dots.forEach((d, k) => {
        d.setAttribute('aria-selected', k === i ? 'true' : 'false');
        d.classList.remove('run');
        if (k === i && !reduceMotion()) { void d.offsetWidth; d.classList.add('run'); }
      });
    };
    // The banner always moves on by itself. With animations off in the visitor's system the
    // next slide appears at once instead of fading in (home.css).
    const play = () => { clearInterval(timer); timer = setInterval(() => go(i + 1), 5000); };
    dots.forEach((d) => d.addEventListener('click', () => { go(+d.dataset.go); play(); }));
    $$('[data-step]', el).forEach((b) => b.addEventListener('click', () => { go(i + +b.dataset.step); play(); }));
    el.addEventListener('mouseenter', () => { clearInterval(timer); el.classList.add('is-paused'); });
    el.addEventListener('mouseleave', () => { el.classList.remove('is-paused'); play(); });
    el.addEventListener('focusin', () => clearInterval(timer));
    el.addEventListener('focusout', (e) => { if (!el.contains(e.relatedTarget)) play(); });
    // Swipe on touch screens.
    let x0 = null;
    el.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
    el.addEventListener('touchend', (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) { go(i + (dx < 0 ? 1 : -1)); play(); }
      x0 = null;
    });
    go(0);
    play();
  });

  $$('[data-rail]').forEach((rail) => {
    const sec = rail.closest('.sec');
    if (!sec) return;
    const buttons = $$('[data-scroll]', sec);
    const update = () => {
      buttons.forEach((b) => {
        b.disabled = +b.dataset.scroll < 0 ? rail.scrollLeft < 4 : rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 4;
      });
    };
    buttons.forEach((b) => b.addEventListener('click', () => {
      rail.scrollBy({ left: +b.dataset.scroll * rail.clientWidth * 0.9, behavior: reduceMotion() ? 'auto' : 'smooth' });
    }));
    rail.addEventListener('scroll', update, { passive: true });
    update();
  });

  // Brand logos: one tile at a time, always, back to the first after the last. Nothing moves
  // when every logo fits. With animations off the row steps without sliding.
  $$('[data-logo-row]').forEach((row) => {
    const sec = row.closest('.sec');
    const arrows = sec?.querySelector('[data-logo-arrows]');
    let timer = null;
    let paused = false;

    const tile = () => {
      const first = row.firstElementChild;
      if (!first) return 0;
      return first.getBoundingClientRect().width + parseFloat(getComputedStyle(row).columnGap || '0');
    };
    const overflows = () => row.scrollWidth - row.clientWidth > 4;
    const atEnd = () => row.scrollLeft + row.clientWidth >= row.scrollWidth - 4;
    const step = (dir) => {
      const behavior = reduceMotion() ? 'auto' : 'smooth';
      if (dir > 0 && atEnd()) row.scrollTo({ left: 0, behavior });
      else if (dir < 0 && row.scrollLeft < 4) row.scrollTo({ left: row.scrollWidth, behavior });
      else row.scrollBy({ left: dir * tile(), behavior });
    };
    const stop = () => { clearInterval(timer); timer = null; };
    const play = () => {
      stop();
      if (!paused && overflows()) timer = setInterval(() => step(1), 3000);
    };
    const fit = () => {
      if (arrows) arrows.hidden = !overflows();
      play();
    };

    sec?.querySelectorAll('[data-logo-step]').forEach((b) => b.addEventListener('click', () => { step(+b.dataset.logoStep); play(); }));
    [row, arrows].forEach((el) => {
      if (!el) return;
      el.addEventListener('mouseenter', () => { paused = true; stop(); });
      el.addEventListener('mouseleave', () => { paused = false; play(); });
      el.addEventListener('focusin', () => { paused = true; stop(); });
      el.addEventListener('focusout', (e) => { if (!el.contains(e.relatedTarget)) { paused = false; play(); } });
    });
    row.addEventListener('touchstart', () => { paused = true; stop(); }, { passive: true });
    row.addEventListener('touchend', () => { paused = false; play(); }, { passive: true });
    new ResizeObserver(fit).observe(row);
    fit();
  });
}
