// Admin behavior. Registered on alpine:init so this file can load
// before app.js (which calls Alpine.start()).

// The day sheet's plot reads its own figures out under the pointer. It is a
// module rather than Alpine because it moves three elements on pointermove
// and reads layout while it does, which is a job for one requestAnimationFrame
// and not for reactivity.
import './day-sheet-plot.js';
import './user-group.js';

// Turns a stored relative path into its public /storage/... address, one
// name at a time, as the storefront's helper of the same name does. Admin
// templates that show a stored image path call it directly, such as the
// Variant images on the product form.
window.storageUrl = function (path) {
    if (!path) return '';
    return '/storage/' + path.split('/').map(encodeURIComponent).join('/');
};

// ------------------------------------------------------------------
// One copy mechanism for every copy button in the admin.
//
// `navigator.clipboard` only exists in a secure context. The admin is
// browsed over plain http on a LAN address as often as it is over
// https, and on http the property is undefined: every one of the six
// copy buttons in the build read `navigator.clipboard.writeText(...)`
// with no guard and no catch, so the expression threw before it copied
// anything and Alpine swallowed the error. The button did nothing, said
// nothing, and worked perfectly on the live site, which is why it went
// unreported for so long.
//
// So: try the async API where it exists, fall back to a selection and
// document.execCommand('copy') where it does not, and when neither
// path works say so. A copy button that cannot copy has to tell the
// person holding the value they still have to take it themselves.
// Returns a promise for a boolean, so a caller can flip its own
// "Copied" state only when the value really did land.
window.vCopy = async function (text) {
    const value = String(text ?? '');
    if (!value) return false;

    if (window.navigator?.clipboard?.writeText) {
        try {
            await window.navigator.clipboard.writeText(value);
            return true;
        } catch (e) {
            // Denied permission, or a non-secure context that still
            // exposes the object. Fall through to the selection path.
        }
    }

    // The fallback every browser has had since long before the async
    // API: a throwaway textarea, selected, copied, removed. It has to
    // be on-screen and non-readonly for iOS to select it at all, so it
    // is parked outside the viewport rather than hidden.
    try {
        const ta = document.createElement('textarea');
        ta.value = value;
        ta.setAttribute('readonly', '');
        ta.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0';
        document.body.appendChild(ta);
        ta.select();
        ta.setSelectionRange(0, value.length);
        const ok = document.execCommand('copy');
        ta.remove();
        if (ok) return true;
    } catch (e) {
        // Nothing left to try.
    }

    window.Alpine?.store('toasts')?.push('Could not reach the clipboard. Select the value and copy it.', 'danger');
    return false;
};

// ------------------------------------------------------------------
// One dialog mechanism for every overlay in the admin.
//
// The admin has four surfaces that behave as dialogs and used to have
// four different amounts of nothing: x-admin.modal, x-admin.confirm-dialog
// (which is a modal), the command palette, and the hand-rolled booking
// modal and detail drawer in the courier-fulfillment extension. Rather
// than four implementations, `x-dialog="<open expression>"` on the panel
// gives all of them the same contract:
//
//   open  -> remember what had focus, move focus into the panel
//            (its [data-v-dialog-initial] if it names one, otherwise its
//            first focusable control), lock the page behind it
//   while open -> Tab and Shift+Tab cycle inside the panel
//   close -> unlock, return focus to what had it
//
// Escape stays with each surface, because each already owns the state
// the key has to clear, and every one of them already handled it.
//
// Stacked dialogs (the fulfillment drawer opening the booking modal, a
// confirm opening over a page) are handled by a stack: only the topmost
// panel answers Tab, and the lock lifts when the last one closes.
// ------------------------------------------------------------------
const V_FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'summary',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

const vDialogStack = [];
let vDialogSeq = 0;

// Rendered and reachable. Anything an ancestor has hidden, collapsed or
// marked inert is not a tab stop, so it is not a trap boundary either.
function vIsVisible(el) {
    return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
}

// tabIndex is the check that matters last: the command palette's results
// are anchors carrying tabindex="-1" so the whole list is one tab stop,
// and a trap that treated the final anchor as its boundary would let Tab
// walk straight out of the panel.
function vFocusable(root) {
    return Array.from(root.querySelectorAll(V_FOCUSABLE))
        .filter((el) => el.tabIndex >= 0 && !el.closest('[inert]') && vIsVisible(el));
}

import { registerV } from '../admin/register';

/**
 * A required field on a tab you are not looking at blocks the save, and the
 * browser says nothing at all.
 *
 * When constraint validation fails the browser focuses the offending control
 * to show its bubble. A control on an inactive tab is display:none, cannot be
 * focused, and the browser abandons the submit reporting only
 * "An invalid form control with name='x' is not focusable" to the console.
 * Nothing saves, no error appears, and the record looks saved.
 *
 * The hook is `invalid`, NOT `submit`: when validation fails the submit event
 * is never dispatched at all, so a submit listener can never see this. The
 * invalid event does fire, once per offending control, and it does not bubble
 * so it has to be caught in the capture phase.
 *
 * Tabs are found by role rather than by any one form's markup, because every
 * tabbed screen here keeps its own state under its own name and they do not
 * agree. Clicking through them is cheap and idempotent; the first that reveals
 * the field wins. If none does, the field is hidden for some other reason and
 * the operator is still told, by name, rather than left with a dead button.
 */
function vIsShown(el) {
    return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
}

function vFieldName(el) {
    const label = el.closest('.v-field')?.querySelector('label, .v-field__label');
    const text = label?.textContent?.trim().replace(/\s*\*?\s*Required\s*$/i, '').trim();
    return text || el.getAttribute('aria-label') || el.name || 'A required field';
}

let vRevealing = false;

document.addEventListener('invalid', (event) => {
    const field = event.target;

    // Visible and invalid is the browser's own job, and it does it well.
    if (!(field instanceof HTMLElement) || vIsShown(field)) {
        return;
    }

    // Suppress the bubble the browser cannot show anyway.
    event.preventDefault();

    // Validation reports every invalid control; only the first needs finding,
    // and the flag is held for the whole walk so the others do not start
    // their own and fight over which tab is showing.
    if (vRevealing) {
        return;
    }
    vRevealing = true;

    vRevealTab(field).finally(() => { vRevealing = false; });
}, true);

/**
 * Bring the tab holding this field forward, then let the browser speak.
 *
 * Asynchronous because the tabs here are driven by Alpine's x-show, which
 * applies on the next frame: checking visibility in the same tick as the
 * click always reads the old state, walks past the right tab, and leaves the
 * operator on whichever tab happened to be last.
 *
 * If no tab reveals it, the field is hidden for some other reason. Put the
 * operator back where they were rather than stranding them somewhere they
 * did not choose, and say what is wrong by name.
 */
async function vBecomesVisible(el, within = 250) {
    const deadline = performance.now() + within;

    while (performance.now() < deadline) {
        await new Promise(requestAnimationFrame);

        if (vIsShown(el)) {
            return true;
        }
    }

    return false;
}

async function vRevealTab(field) {
    const tabs = [...document.querySelectorAll('[role="tab"]')];
    const wasOn = tabs.find((t) => t.getAttribute('aria-selected') === 'true');

    for (const tab of tabs) {
        tab.click();

        // A panel does not gain size the instant its tab is clicked: Alpine
        // applies x-show on the next frame and .v-settle animates in after
        // that. One frame reads the old state, walks past the right tab, and
        // ends up reporting nothing.
        if (await vBecomesVisible(field)) {
            field.focus();
            field.reportValidity();
            return;
        }
    }

    wasOn?.click();

    window.Alpine?.store('toasts')?.push(
        vFieldName(field) + ' is required, and it is on a part of this form that is not currently shown.',
        'danger',
    );
}

document.addEventListener('alpine:init', () => {
    // The migrated v pages now render inside this classic shell (owner
    // ruling 2026-08-17: one admin, one chrome), so their save-doctrine
    // components register on the same Alpine this bundle boots.
    registerV(window.Alpine);

    window.Alpine.directive('dialog', (el, { expression }, { effect, evaluateLater, cleanup }) => {
        const readOpen = evaluateLater(expression || 'true');
        let active = false;
        let restoreTo = null;
        let openedAt = 0;

        const onKeydown = (e) => {
            if (e.key !== 'Tab' || !active) return;
            if (vDialogStack[vDialogStack.length - 1] !== el) return;

            const items = vFocusable(el);
            if (!items.length) {
                e.preventDefault();
                el.focus();
                return;
            }
            const first = items[0];
            const last = items[items.length - 1];
            const current = document.activeElement;

            if (!el.contains(current)) {
                e.preventDefault();
                (e.shiftKey ? last : first).focus();
            } else if (e.shiftKey && current === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && current === last) {
                e.preventDefault();
                first.focus();
            }
        };

        const open = () => {
            if (active) return;
            active = true;
            openedAt = ++vDialogSeq;

            // Only a control the person can actually see is worth coming
            // back to. Opening the booking modal from the detail drawer
            // closes the drawer first, so the trigger is already gone.
            const was = document.activeElement;
            restoreTo = was && was !== document.body && vIsVisible(was) ? was : null;

            vDialogStack.push(el);
            document.documentElement.classList.add('v-scroll-lock');
            if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '-1');

            // After the frame x-show has painted, or the panel is still
            // display:none and nothing in it can take focus.
            requestAnimationFrame(() => {
                if (!active) return;
                const named = el.querySelector('[data-v-dialog-initial]');
                const target = named && vIsVisible(named) ? named : (vFocusable(el)[0] || el);
                target.focus();
            });
        };

        const close = () => {
            if (!active) return;
            active = false;

            const at = vDialogStack.indexOf(el);
            if (at > -1) vDialogStack.splice(at, 1);
            if (!vDialogStack.length) document.documentElement.classList.remove('v-scroll-lock');

            const target = restoreTo;
            restoreTo = null;
            // Something opened on top of us and owns focus now.
            if (!target || vDialogSeq !== openedAt) return;
            requestAnimationFrame(() => {
                if (document.contains(target) && vIsVisible(target)) target.focus();
            });
        };

        effect(() => readOpen((value) => (value ? open() : close())));

        document.addEventListener('keydown', onKeydown, true);
        cleanup(() => {
            document.removeEventListener('keydown', onKeydown, true);
            close();
        });
    });

    // The page's toasts are the kit's: a message pushed here goes to the
    // kit's toast region through its ui:toast event. A topic names the
    // action a message is about, and a new message on the same topic
    // replaces the old one, so a retry that works clears the error the
    // first try left: a refused photo, then the right photo, ends with
    // "Uploaded", not with the stale refusal still up. The kit keeps an
    // error up until it is dismissed and lets anything else fade.
    const toastByTopic = new Map();
    window.Alpine.store('toasts', {
        push(message, tone = 'success', topic = null) {
            const state = { success: 'good', good: 'good', danger: 'bad', bad: 'bad', warning: 'warn', warn: 'warn', info: 'info' }[tone] ?? 'good';
            const region = document.getElementById('admin-toasts');
            if (topic) {
                const earlier = toastByTopic.get(topic);
                if (earlier?.isConnected) earlier.querySelector('[data-dismiss]')?.click();
            }
            const before = region ? region.lastElementChild : null;
            document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state, text: String(message ?? '') } }));
            const made = region ? region.lastElementChild : null;
            if (topic && made && made !== before) toastByTopic.set(topic, made);
        },
    });

    window.Alpine.data('vPalette', (destinations, searchUrl) => ({
        open: false,
        q: '',
        results: [],
        selected: 0,
        searchTimer: null,
        controller: null,
        init() {
            window.addEventListener('open-palette', () => this.show());
            // The admin header's search button.
            document.addEventListener('ui:search', () => this.show());
            window.addEventListener('keydown', (e) => {
                if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                    e.preventDefault();
                    this.show();
                }
            });
        },
        show() {
            this.open = true;
            this.q = '';
            this.results = this.pageMatches('');
            this.selected = 0;
            this.$nextTick(() => this.$refs.input.focus());
        },
        pageMatches(q) {
            const needle = q.toLowerCase();
            return destinations
                .filter((d) => !needle
                    || d.label.toLowerCase().includes(needle)
                    || d.keywords.some((k) => k.toLowerCase().includes(needle)))
                .slice(0, 8)
                .map((d) => ({ label: d.label, sub: d.group, url: d.url, group: 'Pages' }));
        },
        search() {
            this.results = this.pageMatches(this.q);
            this.selected = 0;
            clearTimeout(this.searchTimer);
            if (this.q.length < 2) return;
            this.searchTimer = setTimeout(async () => {
                this.controller?.abort();
                this.controller = new AbortController();
                try {
                    const res = await fetch(`${searchUrl}?q=${encodeURIComponent(this.q)}`, {
                        headers: { Accept: 'application/json' },
                        signal: this.controller.signal,
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    this.results = [...this.pageMatches(this.q), ...data.results];
                } catch (e) {
                    // Aborted (superseded by a newer request) or network error:
                    // keep the current results (page matches) silently.
                    return;
                }
            }, 200);
        },
        go() {
            const hit = this.results[this.selected];
            if (hit) window.location.assign(hit.url);
        },
        move(delta) {
            const max = this.results.length - 1;
            this.selected = Math.min(Math.max(this.selected + delta, 0), Math.max(max, 0));
        },
    }));
});

// Any form marked data-v-form: on submit, flip its submit buttons into the
// loading state (spinner + no double-submit). Guard against re-entry.
document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-v-form]');
    if (!form) return;
    if (form.dataset.vSubmitting === 'true') { e.preventDefault(); return; }
    form.dataset.vSubmitting = 'true';
    form.querySelectorAll('button[type="submit"]').forEach((b) => b.setAttribute('data-loading', 'true'));
});

// bfcache restore (browser Back after a submit) leaves the frozen DOM with
// the submit-guard still latched: buttons stuck spinning and the form
// inert. pageshow fires on bfcache restore (and on a normal load), so use
// it to clear the guard for every data-v-form on the page. Mirrors the
// storefront fix in commit 5e0fa9b.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-v-form]').forEach((form) => {
        delete form.dataset.vSubmitting;
        form.querySelectorAll('button[type="submit"]').forEach((b) => b.removeAttribute('data-loading'));
    });
});

// Rows with data-href navigate on click, unless the click hit an
// interactive element inside the row (link, button, input).
// Supports modifier clicks (ctrl/cmd) to open in new tab.
document.addEventListener('click', (e) => {
    const row = e.target.closest('tr[data-href]');
    if (!row || e.target.closest('a, button, input, select, textarea, label')) return;
    if (e.ctrlKey || e.metaKey) {
        window.open(row.dataset.href, '_blank');
    } else {
        window.location.assign(row.dataset.href);
    }
});

// A page flashes 'success' when a save lands (x-admin.chrome prints it as
// [data-flash-toast]); it shows as one of the kit's toasts. The kit's script
// loads first, so its ui:toast listener is already in place.
document.querySelectorAll('[data-flash-toast]').forEach((el) => {
    document.dispatchEvent(new CustomEvent('ui:toast', {
        detail: { state: el.getAttribute('data-flash-toast'), text: el.textContent.trim() },
    }));
    el.remove();
});

// The kit places its toasts under its own page header, clear of the page's
// buttons. A page written before the kit draws its own head inside the
// content, so its toasts move below that head instead; otherwise an error,
// which stays until dismissed, would sit over the page's Save. Run after the
// kit has placed each new toast (an observer fires after the append).
(function () {
    const region = document.getElementById('admin-toasts');
    if (!region) return;
    const place = () => {
        if (window.innerWidth < 720 || document.body.classList.contains('is-framed')) return;
        const head = document.querySelector('.v-admin .v-head');
        if (!head) return;
        const bar = document.querySelector('.header');
        const floor = (bar ? bar.getBoundingClientRect().bottom : 0) + 16;
        region.style.top = Math.max(Math.round(head.getBoundingClientRect().bottom) + 8, floor) + 'px';
    };
    new MutationObserver(place).observe(region, { childList: true });
    place();
})();

// Keyboard navigation: Enter on focused row with data-href navigates it.
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    const row = e.target.closest('tr[data-href]');
    if (!row || e.target.closest('a, button, input, select, textarea, label')) return;
    if (e.ctrlKey || e.metaKey) {
        window.open(row.dataset.href, '_blank');
    } else {
        window.location.assign(row.dataset.href);
    }
});
