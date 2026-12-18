// A button that is waiting on the server says so at once: the shared
// `is-busy` look (css/parts/busy.css, a spinner in place of the label that
// keeps the button's size) and aria-busy="true". The label stays in the
// markup, so the button keeps its accessible name, and focus never moves.
//
// Plain POST forms get this without any script of their own: the pressed
// submit button turns busy and a second submit of the same form is ignored.
// A form whose own script sends it calls preventDefault and is left alone;
// a form that must stay on the page after posting opts out with data-no-busy.
// A page brought back from the browser's history never shows a stuck spinner.

const KEY = 'busyCount';

function mark(el, n) {
    if (n > 0) {
        el.dataset[KEY] = String(n);
        el.classList.add('is-busy');
        el.setAttribute('aria-busy', 'true');
    } else {
        delete el.dataset[KEY];
        el.classList.remove('is-busy');
        el.removeAttribute('aria-busy');
    }
}

/**
 * Turns a button busy, or back. Counted: a button with two calls on their
 * way stays busy until both have ended. Returns how many are still on their way.
 */
export function busy(el, on = true) {
    if (!el) return 0;
    const n = Math.max(0, (Number(el.dataset[KEY]) || 0) + (on ? 1 : -1));
    mark(el, n);
    return n;
}

export function isBusy(el) {
    return !!el && Number(el.dataset?.[KEY]) > 0;
}

/** Clears every button this helper marked, and every form it held, under a root. */
export function clearBusy(root) {
    root.querySelectorAll('[data-busy-count]').forEach((el) => mark(el, 0));
    root.querySelectorAll('form[data-submitting]').forEach((form) => { delete form.dataset.submitting; });
}

const modified = (e) => e.button > 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey;

/**
 * A POST form that leaves the page: the pressed button turns busy and later
 * submits of the same form are ignored. The button is not disabled, so the
 * browser still sends its name and value. A form that fails the browser's
 * own validation never fires submit, so it cannot get stuck.
 */
export function onSubmit(e) {
    const form = e.target;
    if (!form || form.tagName !== 'FORM' || e.defaultPrevented) return;
    const submitter = e.submitter || null;
    const method = (submitter?.getAttribute('formmethod') || form.getAttribute('method') || 'get').toLowerCase();
    if (method !== 'post' || 'noBusy' in form.dataset) return;
    const target = submitter?.getAttribute('formtarget') || form.getAttribute('target');
    if (target && target !== '_self') return;

    if (form.dataset.submitting) {
        e.preventDefault();
        return;
    }
    form.dataset.submitting = '1';
    busy(submitter || form.querySelector('button[type="submit"], button:not([type])'), true);
}

/** A link marked data-busy-link turns busy until the page leaves; a second press does nothing. */
export function onLinkClick(e) {
    const link = e.target?.closest?.('a[data-busy-link]');
    if (!link || e.defaultPrevented || modified(e)) return;
    if (isBusy(link)) {
        e.preventDefault();
        return;
    }
    busy(link, true);
}

export function initBusy(win = window, doc = document) {
    win.addEventListener('submit', onSubmit);
    doc.addEventListener('click', onLinkClick);
    win.addEventListener('pageshow', (e) => { if (e.persisted) clearBusy(doc); });
}
