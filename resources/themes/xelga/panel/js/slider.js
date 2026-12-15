/* The Slider module's own editor: Slides, Settings and Status tabs. On Slides, a canvas shows the
   chosen slide at the size of the chosen device with its layers drawn where they sit; a layer is
   moved by dragging it (or with its anchor and offsets), and Play runs the slide transition and
   the layers' show and hide effects. The canvas is an editing surface for placing layers, not a
   view of the store. */

import { fontStyle } from './util.js';

const DEVICES = [['desktop', 'Desktop', 'monitor', 1440], ['tablet', 'Tablet', 'tablet', 1024], ['phone', 'Phone', 'phone', 390]];
const WIDTH = { desktop: 1440, tablet: 1024, phone: 390 };
const ANCHOR = { start: 0, center: 50, end: 100, top: 0, middle: 50, bottom: 100 };
const clone = (o) => JSON.parse(JSON.stringify(o));

const fieldsOf = (c, key) => {
  const slides = c.M.fields('slider').find((f) => f.key === 'slides');
  return key === 'slide' ? slides.fields.filter((f) => f.key !== 'layers') : slides.fields.find((f) => f.key === 'layers').fields;
};
const slidesField = (c) => c.M.fields('slider').find((f) => f.key === 'slides');
const layersField = (c) => slidesField(c).fields.find((f) => f.key === 'layers');

export function sliderArea(c, nameRow) {
  const { e, esc, icon, schemaGroups } = c;
  const s = e.draft.settings;
  s.slides = s.slides || [];
  const tab = e.sliderTab || 'slides';
  const bar = '<div class="seg xp-seg xf-tabs" role="tablist" aria-label="Slider">' + [['slides', 'Slides', 'image'], ['settings', 'Settings', 'settings'], ['status', 'Status', 'eye']].map(([k, l, ic]) =>
    '<button type="button" class="seg__opt" role="tab" data-stab="' + k + '" aria-selected="' + (tab === k) + '" aria-checked="' + (tab === k) + '">' + icon(ic) + '<span>' + l + '</span></button>').join('') + '</div>';
  if (tab === 'settings') return [bar, nameRow].concat(schemaGroups(e, 'slider', s, ''));
  if (tab === 'status') return [bar].concat(schemaGroups(e, 'status', s.status || {}, 'status.'));
  return [bar, slidesHtml(c)];
}

function slidesHtml(c) {
  const { e, esc, icon } = c;
  const s = e.draft.settings, slides = s.slides;
  const si = Math.min(e.slide || 0, Math.max(0, slides.length - 1));
  e.slide = si;
  const strip = '<div class="xsl-strip" role="list">' + slides.map((sl, i) => '<button type="button" role="listitem" class="xsl-chip' + (i === si ? ' is-on' : '') + '" data-sslide="' + i + '"' + (i === si ? ' aria-current="true"' : '') + '>' +
    '<span class="xsl-chip__n">' + (i + 1) + '</span><span class="xsl-chip__name">' + esc(sl.name || 'Slide ' + (i + 1)) + '</span>' + (sl.status && sl.status.enabled === false ? '<span class="xr-mark xr-mark--off">Off</span>' : '') + '</button>').join('') +
    (slides.length < 20 ? '<button type="button" class="btn btn--secondary btn--row" data-saddslide>' + icon('plus') + '<span>Slide</span></button>' : '') + '</div>';
  if (!slides.length) return '<div class="xsl">' + strip + '<p class="xr-empty">No slides yet.</p></div>';
  const sl = slides[si];
  sl.layers = sl.layers || [];
  const dev = e.device || 'desktop';
  const li = e.layer != null && e.layer < sl.layers.length ? e.layer : null;
  e.layer = li;
  const slideActs = '<div class="xsl-acts"><span class="xsl-acts__label">Slide ' + (si + 1) + '</span>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-smove="-1" aria-label="Move slide earlier"' + (si === 0 ? ' disabled' : '') + '>' + icon('left') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-smove="1" aria-label="Move slide later"' + (si === slides.length - 1 ? ' disabled' : '') + '>' + icon('right') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-sdup aria-label="Duplicate slide"' + (slides.length >= 20 ? ' disabled' : '') + '>' + icon('copy') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-srm aria-label="Remove slide">' + icon('trash') + '</button></div>';
  const tools = '<div class="xsl-tools"><div class="seg xp-seg" role="radiogroup" aria-label="Device">' + DEVICES.map(([k, l, ic]) => '<button type="button" class="seg__opt" role="radio" data-sdev="' + k + '" aria-checked="' + (dev === k) + '">' + icon(ic) + '<span>' + l + '</span></button>').join('') + '</div>' +
    '<button type="button" class="btn btn--secondary btn--row" data-splay>' + icon('play') + '<span>Play</span></button>' +
    '<button type="button" class="btn btn--secondary btn--row" data-saddlayer>' + icon('plus') + '<span>Layer</span></button>' + slideActs + '</div>';
  const h = +s['height_' + dev] || 400;
  const bg = imageFor(sl, dev);
  const canvas = '<div class="xsl-canvas xsl-canvas--' + dev + '" data-canvas data-w="' + WIDTH[dev] + '" style="aspect-ratio:' + WIDTH[dev] + ' / ' + h + '">' +
    '<div class="xsl-bg" data-sbg' + (bg ? ' style="background-image:url(\'' + esc(c.B.media_base + bg).replace(/'/g, '%27') + '\')"' : '') + '>' + (bg ? '' : '<span class="xsl-bg__none">' + (sl.video ? 'Video background' : 'No image') + '</span>') + '</div>' +
    (sl.overlay_on ? '<div class="xsl-overlay" style="background:' + esc(colorOf(c, sl.overlay, 'background')) + ';opacity:.45"></div>' : '') +
    sl.layers.map((ly, j) => layerHtml(c, ly, j, dev, j === li)).join('') + '</div>';
  const layerList = '<ol class="xsl-layers" aria-label="Layers, back to front">' + sl.layers.map((ly, j) => '<li class="xsl-lrow' + (j === li ? ' is-on' : '') + '"><button type="button" class="xsl-lrow__main" data-slayer="' + j + '">' +
    '<span class="xsl-lrow__kind">' + esc(kindLabel(c, ly.kind)) + '</span><span class="xsl-lrow__text">' + esc(layerName(ly)) + '</span>' + (ly.status && ly.status.enabled === false ? '<span class="xr-mark xr-mark--off">Off</span>' : '') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-slmove="' + j + '" data-dir="-1" aria-label="Send back"' + (j === 0 ? ' disabled' : '') + '>' + icon('down') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-slmove="' + j + '" data-dir="1" aria-label="Bring forward"' + (j === sl.layers.length - 1 ? ' disabled' : '') + '>' + icon('up') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon" data-sldup="' + j + '" aria-label="Duplicate layer">' + icon('copy') + '</button>' +
    '<button type="button" class="btn btn--ghost btn--row btn--icon xr-del" data-slrm="' + j + '" aria-label="Remove layer">' + icon('trash') + '</button></li>').join('') + '</ol>';
  return '<div class="xsl">' + strip + '<div class="xsl-work"><div class="xsl-stage">' + tools + canvas + (sl.layers.length ? layerList : '<p class="xr-empty">No layers on this slide yet.</p>') + '</div>' +
    '<div class="xsl-props">' + propsHtml(c, sl, si, li, dev) + '</div></div></div>';
}

function propsHtml(c, sl, si, li, dev) {
  const { e, esc, icon, row, group, schemaGroups, numberControl } = c;
  const which = li === null ? 'slide' : (e.props || 'layer');
  const seg = '<div class="seg xp-seg" role="tablist" aria-label="Edit">' + [['slide', 'Slide'], ['layer', 'Layer']].map(([k, l]) => '<button type="button" class="seg__opt" role="tab" data-sprops="' + k + '" aria-selected="' + (which === k) + '" aria-checked="' + (which === k) + '"' + (k === 'layer' && li === null ? ' disabled' : '') + '>' + l + '</button>').join('') + '</div>';
  const base = 'slides.' + si + '.';
  if (which === 'slide') {
    const fields = fieldsOf(c, 'slide').filter((f) => c.M.shown(f, sl)).map((f) => c.field(f, sl, base)).join('');
    return seg + c.area([group('slider:slide', 'Slide ' + (si + 1), [fields])].concat(schemaGroups(e, 'status', sl.status || {}, base + 'status.')));
  }
  const ly = sl.layers[li], lp = base + 'layers.' + li + '.';
  const fields = fieldsOf(c, 'layer').filter((f) => f.kind !== 'position' && f.kind !== 'effect' && c.M.shown(f, ly)).map((f) => c.field(f, ly, lp)).join('');
  const pos = (ly.position || {})[dev] || { anchor: 'middle_center', x: 0, y: 0 };
  const anchors = '<div class="xsl-anchor" role="radiogroup" aria-label="Anchor">' + ['top_start', 'top_center', 'top_end', 'middle_start', 'middle_center', 'middle_end', 'bottom_start', 'bottom_center', 'bottom_end'].map((a) =>
    '<button type="button" role="radio" class="xsl-anchor__dot" data-sanchor="' + a + '" aria-checked="' + (pos.anchor === a) + '" aria-label="' + a.replace('_', ' ') + '"></button>').join('') + '</div>';
  const posRows = [
    row(lp + 'position.' + dev + '.anchor', 'Anchor on ' + dev, anchors),
    row(lp + 'position.' + dev + '.x', 'Across', numberControl('xsl-x', pos.x, 'px', { min: -4000, max: 4000, attrs: ' data-num="' + lp + 'position.' + dev + '.x"' }), { for: 'xsl-x' }),
    row(lp + 'position.' + dev + '.y', 'Down', numberControl('xsl-y', pos.y, 'px', { min: -4000, max: 4000, attrs: ' data-num="' + lp + 'position.' + dev + '.y"' }), { for: 'xsl-y' }),
  ];
  const fx = fieldsOf(c, 'layer').filter((f) => f.kind === 'effect');
  return seg + c.area([
    group('slider:layer', esc(kindLabel(c, ly.kind)) + ' layer', [fields]),
    group('slider:position', 'Position', posRows),
    group('slider:effects', 'Effects', fx.map((f) => c.field(f, ly, lp))),
  ].concat(schemaGroups(e, 'status', ly.status || {}, lp + 'status.')));
}

function kindLabel(c, k) { const f = fieldsOf(c, 'layer').find((x) => x.key === 'kind'); const o = f.options.find((x) => x[0] === k); return o ? o[1] : k; }
function layerName(ly) {
  if (ly.kind === 'text') return String(ly.text || '').slice(0, 40);
  if (ly.kind === 'button') return ly.label || '';
  if (ly.kind === 'image') return ly.image ? ly.image.split('/').pop() : '';
  return '';
}
function imageFor(sl, dev) { return (dev === 'phone' && (sl.image_phone || sl.image_tablet)) || (dev !== 'desktop' && sl.image_tablet) || sl.image || ''; }

function colorOf(c, ref, role) {
  const { M } = c;
  if (ref === 'inherit' || ref == null) return M.R.role(role);
  if (typeof ref === 'string' && ref.indexOf('scheme:') === 0) return M.R.role(ref.slice(7));
  const col = M.pick('color', ref);
  if (!col) return 'transparent';
  const s = col.settings;
  if (+s.opacity >= 100) return s.hex;
  const n = parseInt(s.hex.slice(1), 16);
  return 'rgba(' + ((n >> 16) & 255) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + s.opacity / 100 + ')';
}
function pxOf(c, kind, ref) { const it = ref === 'inherit' || ref == null ? c.M.def(kind) : c.M.pick(kind, ref); return it ? +it.settings.px : 16; }

function layerHtml(c, ly, j, dev, on) {
  const { esc } = c;
  const pos = (ly.position || {})[dev] || { anchor: 'middle_center', x: 0, y: 0 };
  const [v, hpos] = pos.anchor.split('_');
  const px = ANCHOR[hpos], py = ANCHOR[v];
  const st = 'left:calc(' + px + '% + ' + (+pos.x || 0) + 'px * var(--k, 1));top:calc(' + py + '% + ' + (+pos.y || 0) + 'px * var(--k, 1));transform:translate(-' + px + '%, -' + py + '%)' +
    (ly.width ? ';width:calc(' + ly.width + 'px * var(--k, 1))' : '');
  let inner;
  if (ly.kind === 'text') {
    const font = ly.font === 'inherit' || ly.font == null ? c.M.def('font') : c.M.pick('font', ly.font);
    inner = '<span class="xsl-text" style="font-size:calc(' + pxOf(c, 'font_size', ly.size) + 'px * var(--k, 1));color:' + esc(colorOf(c, ly.color, 'text')) + (font ? ';' + esc(fontStyle(font.settings)) : '') + '">' + esc(ly.text || '').replace(/\n/g, '<br>') + '</span>';
  } else if (ly.kind === 'image') inner = ly.image ? '<img src="' + esc(c.B.media_base + ly.image) + '" alt="" draggable="false">' : '<span class="xsl-ph">Image</span>';
  else if (ly.kind === 'button') inner = '<span class="xsl-btn" style="background:' + esc(c.M.R.role('button')) + ';color:' + esc(c.M.R.role('button_text')) + '">' + esc(ly.label || 'Button') + '</span>';
  else if (ly.kind === 'shape') inner = '<span class="xsl-shape" style="background:' + esc(colorOf(c, ly.color, 'accent')) + ';height:calc(' + (ly.height || 80) + 'px * var(--k, 1));border-radius:calc(' + (ly.radius || 0) + 'px * var(--k, 1))"></span>';
  else if (ly.kind === 'video') inner = '<span class="xsl-ph">Video</span>';
  else inner = '<span class="xsl-dot" style="background:' + esc(colorOf(c, ly.color, 'accent')) + '"></span>';
  return '<div class="xsl-layer xsl-layer--' + esc(ly.kind) + (on ? ' is-on' : '') + (ly.status && ly.status.enabled === false ? ' is-off' : '') + '" data-layerbox="' + j + '" style="' + st + '"><div class="xsl-layer__in">' + inner + '</div></div>';
}

/** Clicks on the Slides and Settings tabs; true when the slider changed. */
export function sliderClick(c, ev) {
  const t = ev.target, { e } = c, s = e.draft.settings;
  let x;
  if ((x = t.closest('[data-stab]'))) { e.sliderTab = x.dataset.stab; c.rerender('[data-stab="' + x.dataset.stab + '"]'); return false; }
  if ((x = t.closest('[data-sdev]'))) { e.device = x.dataset.sdev; c.rerender('[data-sdev="' + e.device + '"]'); return false; }
  if ((x = t.closest('[data-sprops]'))) { e.props = x.dataset.sprops; c.rerender('[data-sprops="' + e.props + '"]'); return false; }
  if ((x = t.closest('[data-sslide]'))) { e.slide = +x.dataset.sslide; e.layer = null; e.props = 'slide'; c.rerender('[data-sslide="' + e.slide + '"]'); return false; }
  if ((x = t.closest('[data-slayer]'))) { e.layer = +x.dataset.slayer; e.props = 'layer'; c.rerender('[data-slayer="' + e.layer + '"]'); return false; }
  if (t.closest('[data-splay]')) { play(c); return false; }
  if (t.closest('[data-saddslide]')) { s.slides.push(c.M.itemDefaults(slidesField(c))); s.slides[s.slides.length - 1].name = 'Slide ' + s.slides.length; e.slide = s.slides.length - 1; e.layer = null; e.props = 'slide'; c.rerender('[data-sslide="' + e.slide + '"]'); return true; }
  const sl = s.slides[e.slide || 0];
  if ((x = t.closest('[data-smove]'))) { const i = e.slide, j = i + +x.dataset.smove; if (j < 0 || j >= s.slides.length) return false; [s.slides[i], s.slides[j]] = [s.slides[j], s.slides[i]]; e.slide = j; c.rerender('[data-sslide="' + j + '"]'); return true; }
  if (t.closest('[data-sdup]')) { s.slides.splice(e.slide + 1, 0, clone(sl)); e.slide += 1; c.rerender('[data-sslide="' + e.slide + '"]'); return true; }
  if (t.closest('[data-srm]')) { s.slides.splice(e.slide, 1); e.slide = Math.max(0, e.slide - 1); e.layer = null; c.rerender('[data-saddslide]'); return true; }
  if ((x = t.closest('[data-saddlayer]'))) {
    const kinds = fieldsOf(c, 'layer').find((f) => f.key === 'kind').options;
    c.menu(x, kinds.map(([k, l]) => ({ label: l, run: () => {
      const ly = c.M.itemDefaults(layersField(c));
      ly.kind = k;
      sl.layers.push(ly);
      e.layer = sl.layers.length - 1; e.props = 'layer';
      c.rerender('[data-slayer="' + e.layer + '"]'); c.changed();
    } })), 200);
    return false;
  }
  if ((x = t.closest('[data-slmove]'))) { const i = +x.dataset.slmove, j = i + +x.dataset.dir; [sl.layers[i], sl.layers[j]] = [sl.layers[j], sl.layers[i]]; e.layer = j; c.rerender('[data-slayer="' + j + '"]'); return true; }
  if ((x = t.closest('[data-sldup]'))) { const i = +x.dataset.sldup; sl.layers.splice(i + 1, 0, clone(sl.layers[i])); e.layer = i + 1; c.rerender('[data-slayer="' + e.layer + '"]'); return true; }
  if ((x = t.closest('[data-slrm]'))) { sl.layers.splice(+x.dataset.slrm, 1); e.layer = null; e.props = 'slide'; c.rerender('[data-saddlayer]'); return true; }
  if ((x = t.closest('[data-sanchor]'))) {
    const ly = sl.layers[e.layer], dev = e.device || 'desktop';
    ly.position[dev] = Object.assign({}, ly.position[dev], { anchor: x.dataset.sanchor, x: 0, y: 0 });
    c.rerender('[data-sanchor="' + x.dataset.sanchor + '"]');
    return true;
  }
  const box = t.closest('[data-layerbox]');
  if (box && !e.dragged) { e.layer = +box.dataset.layerbox; e.props = 'layer'; c.rerender(); return false; }
  return false;
}

/** The canvas scale (device px to screen px) and dragging layers. */
export function bindSlider(c, form) {
  const canvas = form.querySelector('[data-canvas]');
  if (!canvas) return;
  const { e } = c;
  const scale = () => { const k = canvas.clientWidth / +canvas.dataset.w; canvas.style.setProperty('--k', String(k)); return k; };
  scale();
  if (window.ResizeObserver) new ResizeObserver(scale).observe(canvas);
  canvas.addEventListener('pointerdown', (ev) => {
    const box = ev.target.closest('[data-layerbox]');
    if (!box) return;
    ev.preventDefault();
    const j = +box.dataset.layerbox, dev = e.device || 'desktop', sl = e.draft.settings.slides[e.slide || 0], ly = sl.layers[j];
    const k = scale(), startX = ev.clientX, startY = ev.clientY, pos = Object.assign({ anchor: 'middle_center', x: 0, y: 0 }, ly.position[dev]);
    let moved = false;
    e.dragged = false;
    const move = (m) => {
      const dx = Math.round((m.clientX - startX) / k), dy = Math.round((m.clientY - startY) / k);
      if (!moved && Math.abs(dx) + Math.abs(dy) < 3) return;
      moved = true;
      ly.position[dev] = Object.assign({}, pos, { x: pos.x + dx, y: pos.y + dy });
      const [v, hpos] = pos.anchor.split('_');
      box.style.left = 'calc(' + ANCHOR[hpos] + '% + ' + ly.position[dev].x + 'px * var(--k, 1))';
      box.style.top = 'calc(' + ANCHOR[v] + '% + ' + ly.position[dev].y + 'px * var(--k, 1))';
    };
    const up = () => {
      document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
      e.layer = j; e.props = 'layer';
      if (moved) { e.dragged = true; setTimeout(() => { e.dragged = false; }, 0); c.changed(); }
      c.rerender();
    };
    document.addEventListener('pointermove', move);
    document.addEventListener('pointerup', up);
  });
}

/* Play: the slide transition on the background, then each layer's show effect, then after the
   slide's time its hide effect. */
const EASE = { ease: 'ease', linear: 'linear', 'ease-in': 'ease-in', 'ease-out': 'ease-out', back: 'cubic-bezier(.34, 1.56, .64, 1)', bounce: 'cubic-bezier(.68, -0.55, .27, 1.55)' };
function frames(fx) {
  const d = (+fx.distance || 40) + 'px', a = (+fx.angle || 20) + 'deg';
  switch (fx.effect) {
    case 'fade': return [{ opacity: 0 }, { opacity: 1 }];
    case 'left': return [{ opacity: 0, transform: 'translateX(-' + d + ')' }, { opacity: 1, transform: 'none' }];
    case 'right': return [{ opacity: 0, transform: 'translateX(' + d + ')' }, { opacity: 1, transform: 'none' }];
    case 'top': return [{ opacity: 0, transform: 'translateY(-' + d + ')' }, { opacity: 1, transform: 'none' }];
    case 'bottom': return [{ opacity: 0, transform: 'translateY(' + d + ')' }, { opacity: 1, transform: 'none' }];
    case 'back': return [{ opacity: 0, transform: 'scale(.6)' }, { opacity: 1, transform: 'none' }];
    case 'front': return [{ opacity: 0, transform: 'scale(1.4)' }, { opacity: 1, transform: 'none' }];
    case 'rotate': return [{ opacity: 0, transform: 'rotate(' + a + ')' }, { opacity: 1, transform: 'none' }];
    case 'skew': return [{ opacity: 0, transform: 'skewX(' + a + ')' }, { opacity: 1, transform: 'none' }];
    default: return null;
  }
}
const TRANSITION = {
  slide: [{ transform: 'translateX(100%)' }, { transform: 'none' }],
  fade: [{ opacity: 0 }, { opacity: 1 }],
  stack: [{ transform: 'translateY(100%)' }, { transform: 'none' }],
  mask: [{ clipPath: 'inset(0 100% 0 0)' }, { clipPath: 'inset(0 0 0 0)' }],
  scale: [{ transform: 'scale(1.25)', opacity: 0 }, { transform: 'none', opacity: 1 }],
  flow: [{ transform: 'translateX(60%) scale(.8)', opacity: 0 }, { transform: 'none', opacity: 1 }],
  wave: [{ clipPath: 'circle(0% at 0% 50%)' }, { clipPath: 'circle(150% at 0% 50%)' }],
  focus: [{ filter: 'blur(14px)', opacity: 0 }, { filter: 'none', opacity: 1 }],
  parallax: [{ transform: 'translateX(40%)' }, { transform: 'none' }],
};
function play(c) {
  const { e } = c;
  const pane = c.pane(), canvas = pane && pane.querySelector('[data-canvas]');
  if (!canvas || !canvas.animate) return;
  const s = e.draft.settings, sl = s.slides[e.slide || 0];
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const bg = canvas.querySelector('[data-sbg]');
  if (bg && !reduce) bg.animate(TRANSITION[s.transition] || TRANSITION.fade, { duration: +s.speed || 700, easing: 'ease' });
  const stay = +sl.duration || +s.delay || 6000;
  canvas.querySelectorAll('[data-layerbox]').forEach((box) => {
    const ly = sl.layers[+box.dataset.layerbox], inner = box.querySelector('.xsl-layer__in');
    if (!ly || reduce) return;
    const show = frames(ly.show || {}), hide = frames(ly.hide || {});
    const start = (+s.speed || 0) + (+(ly.show || {}).delay || 0);
    if (show) inner.animate(show, { duration: +(ly.show.duration) || 600, delay: start, easing: EASE[ly.show.easing] || 'ease', fill: 'backwards' });
    if (hide) inner.animate(hide.slice().reverse(), { duration: +(ly.hide.duration) || 600, delay: Math.max(start, stay - (+(ly.hide.duration) || 600)) + (+(ly.hide.delay) || 0), easing: EASE[ly.hide.easing] || 'ease', fill: 'forwards' })
      .finished.then((an) => an.cancel()).catch(() => {});
  });
}
