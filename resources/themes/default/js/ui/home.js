import { $$, reduceMotion } from './util.js';

/** Banner sliders and product rows. */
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
    const play = () => { if (reduceMotion()) return; clearInterval(timer); timer = setInterval(() => go(i + 1), 6000); };
    dots.forEach((d) => d.addEventListener('click', () => { go(+d.dataset.go); play(); }));
    $$('[data-step]', el).forEach((b) => b.addEventListener('click', () => { go(i + +b.dataset.step); play(); }));
    el.addEventListener('mouseenter', () => { clearInterval(timer); el.classList.add('is-paused'); });
    el.addEventListener('mouseleave', () => { el.classList.remove('is-paused'); play(); });
    el.addEventListener('focusin', () => clearInterval(timer));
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
}
