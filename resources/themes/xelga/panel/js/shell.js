/* The panel's frame: the theme menu (an accordion, one section open at a time), folding it to
   icons, the drawer below 1180px, and folding the admin sidebar to icons while in the panel.
   The choices to fold are kept in this browser. */
import { icon } from './util.js';

const KEY = 'xelga-panel.ui';
let ui = {};
try { ui = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { ui = {}; }
const saveUi = () => { try { localStorage.setItem(KEY, JSON.stringify(ui)); } catch (e) { /* the choice is not kept; the panel still works */ } };

const drawer = () => window.matchMedia('(max-width: 1179px)').matches;

export function startShell(root) {
  const html = document.documentElement;

  /* the admin sidebar folds to icons in the panel, unless this browser chose its labels */
  if (ui.adminFull === true) html.classList.add('is-nav-full');
  const nav = document.querySelector('.nav');
  if (nav) {
    const fold = document.createElement('button');
    fold.type = 'button';
    fold.className = 'nav-fold';
    const sync = () => {
      const full = html.classList.contains('is-nav-full');
      fold.setAttribute('aria-label', full ? 'Fold admin menu to icons' : 'Show admin menu labels');
      fold.innerHTML = icon(full ? 'collapse' : 'expand');
    };
    fold.addEventListener('click', () => { ui.adminFull = html.classList.toggle('is-nav-full'); saveUi(); sync(); });
    nav.appendChild(fold);
    sync();
  }

  const tree = root.querySelector('.xp-tree');
  const foldBtn = root.querySelector('[data-icons]');
  const syncFold = () => {
    const on = root.classList.contains('is-icons') && !drawer();
    foldBtn.innerHTML = icon(on ? 'expand' : 'collapse');
    foldBtn.setAttribute('aria-label', on ? 'Show theme menu labels' : 'Fold theme menu to icons');
    tree.querySelectorAll('.xp-menu__item').forEach((a) => {
      if (on) a.setAttribute('aria-label', a.dataset.label); else a.removeAttribute('aria-label');
    });
  };
  if (ui.menuIcons) root.classList.add('is-icons');
  syncFold();
  window.addEventListener('resize', syncFold);

  const openKids = (li, open) => {
    const a = li.querySelector(':scope > [data-kids]');
    const kids = li.querySelector(':scope > .xp-tree__kids');
    if (!a || !kids) return;
    li.classList.toggle('is-open', open);
    a.setAttribute('aria-expanded', String(open));
    kids.hidden = !open;
  };

  tree.addEventListener('click', (e) => {
    const a = e.target.closest('[data-kids]');
    if (!a) return;
    /* folded to icons, a section opens its first page; otherwise it opens its list and closes any other */
    if (root.classList.contains('is-icons') && !drawer()) return;
    e.preventDefault();
    const li = a.closest('.xp-tree__sec');
    const open = a.getAttribute('aria-expanded') !== 'true';
    tree.querySelectorAll('.xp-tree__sec').forEach((x) => { if (x !== li) openKids(x, false); });
    openKids(li, open);
  });

  const openMenu = () => {
    root.classList.add('is-menu-open');
    html.classList.add('is-overlay-open');
    const c = tree.querySelector('[aria-current="page"]') || tree.querySelector('a');
    if (c) setTimeout(() => c.focus(), 30);
  };
  const closeMenu = (focus) => {
    if (!root.classList.contains('is-menu-open')) return;
    root.classList.remove('is-menu-open');
    html.classList.remove('is-overlay-open');
    if (focus) { const b = root.querySelector('[data-openmenu]'); if (b) b.focus(); }
  };
  root.addEventListener('click', (e) => {
    if (e.target.closest('[data-openmenu]')) { openMenu(); return; }
    if (e.target.closest('[data-closemenu]')) { closeMenu(true); return; }
    if (e.target.closest('[data-icons]')) { ui.menuIcons = root.classList.toggle('is-icons'); saveUi(); syncFold(); }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && root.classList.contains('is-menu-open') && !document.querySelector('.xj-overlay, .xj-pop, .xp-popwrap')) closeMenu(true);
  });
}
