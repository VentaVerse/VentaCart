/* The theme panel: its frame on every page, and the list and editor where a page has one. */
import { startShell } from './shell.js';
import { startWorkspace } from './workspace.js';

const start = () => {
  const root = document.querySelector('[data-panel]');
  if (!root) return;
  startShell(root);
  const work = document.getElementById('xp-work');
  const data = document.getElementById('xp-boot');
  if (work && data) {
    try {
      startWorkspace(work, JSON.parse(data.textContent));
    } catch (e) {
      work.innerHTML = '<div class="empty"><p class="empty__title">This page could not start. Reload it.</p></div>';
      throw e;
    }
  }
};
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
