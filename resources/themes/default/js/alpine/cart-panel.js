// The cart panel: slides in from the right after a product is added, or when
// the cart icon is pressed. The line just added comes first, lines that cannot
// be bought come last, and everything shown is the server's answer. Ticking,
// quantities and removing are shared with the cart page (../cart/lines.js).

import { cartLines, mix } from '../cart/lines.js';
import { first, isOff, linesOf } from '../cart/store.js';

const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default function register(Alpine) {
    Alpine.data('cartPanel', (config = {}) => mix(cartLines(config), {
        isOpen: false,
        newId: null,
        warnId: null,
        opener: null,
        closing: 0,

        init() {
            this.initLines();
            window.addEventListener('cart-added', (e) => this.added(e.detail || {}));
            window.addEventListener('cart-panel-open', (e) => this.open(e.detail?.opener || null, true, true));
            // A page brought back from the browser's history starts with the panel closed.
            window.addEventListener('pageshow', (e) => { if (e.persisted) this.shut(); });
            this.rootEl.dataset.ready = '1';
        },

        dialog() {
            return this.rootEl?.querySelector('dialog') || null;
        },

        // The line just added is no longer first once it is gone.
        afterTake() {
            if (this.newId !== null && !this.lines.some((l) => l.id === this.newId)) this.newId = null;
        },

        // ---------- what is shown ----------

        /** Lines that can be bought, the one just added first, then the rest. */
        get panelLines() {
            return first(this.activeLines, this.newId).concat(this.offLines);
        },

        panelLinesOf(group) {
            const lines = linesOf(group, this.lines);
            const active = lines.filter((l) => !isOff(l));
            return first(active, this.newId).concat(lines.filter((l) => isOff(l)));
        },

        shownOrder() {
            return this.groups && this.groups.length
                ? this.shownGroups().flatMap((g) => this.panelLinesOf(g))
                : this.panelLines;
        },

        lineWarning(line) {
            return this.warnId === line.id ? this.stockWarning : '';
        },

        setLineQty(line, value) {
            this.warnId = line.id;
            return this.setQty(line, value);
        },

        stepLine(line, delta) {
            this.warnId = line.id;
            return this.step(line, delta);
        },

        // ---------- opening and closing ----------

        added({ lineId = null, opener = null }) {
            this.newId = lineId;
            const wasOpen = this.isOpen;
            this.open(opener, !wasOpen, false);
            const line = this.lines.find((l) => l.id === lineId);
            if (line) this.announce(`Added ${line.name}${line.variant_label ? `, ${line.variant_label}` : ''} to cart`);
        },

        open(opener = null, focusHeading = true, fetchCart = false) {
            const dialog = this.dialog();
            if (!dialog) return;
            if (opener) this.opener = opener;
            clearTimeout(this.closing);
            if (fetchCart || !this.loaded) this.enqueue(() => this.resync());

            if (!dialog.open) {
                // The menu drawer closes first, so only one window is open.
                window.dispatchEvent(new CustomEvent('menu-close'));
                const gap = window.innerWidth - document.documentElement.clientWidth;
                document.documentElement.style.setProperty('--scrollbar-gap', `${gap}px`);
                document.documentElement.classList.add('has-panel');
                dialog.showModal();
                void dialog.offsetWidth;
                dialog.classList.add('is-in');
            }
            this.isOpen = true;
            this.$nextTick(() => {
                const body = this.rootEl.querySelector('[data-panel-body]');
                if (body) body.scrollTop = 0;
                if (focusHeading) this.rootEl.querySelector('[data-panel-title]')?.focus();
            });
        },

        close() {
            const dialog = this.dialog();
            if (!dialog || !dialog.open || !this.isOpen) return;
            this.isOpen = false;
            dialog.classList.remove('is-in');
            this.closing = setTimeout(() => this.finish(true), reduceMotion() ? 150 : 200);
        },

        /** Closes at once, with no animation and no focus move. */
        shut() {
            clearTimeout(this.closing);
            this.isOpen = false;
            this.dialog()?.classList.remove('is-in');
            this.finish(false);
        },

        finish(returnFocus) {
            const dialog = this.dialog();
            if (dialog?.open) dialog.close();
            document.documentElement.classList.remove('has-panel');
            document.documentElement.style.removeProperty('--scrollbar-gap');
            this.newId = null;
            this.warnId = null;
            this.stockNote('');
            const back = this.opener && document.contains(this.opener) && this.opener.offsetParent !== null
                ? this.opener
                : document.querySelector('[data-cart-icon]');
            this.opener = null;
            if (returnFocus) back?.focus();
        },

        backdrop(event) {
            if (event.target === this.dialog()) this.close();
        },

        // The cart became empty: focus goes to the way back to shopping.
        emptied() {
            this.newId = null;
            if (!this.isOpen) return;
            this.$nextTick(() => this.rootEl.querySelector('[data-fk="shop"]')?.focus());
        },

        // Tab stays inside the panel.
        trap(event) {
            const dialog = this.dialog();
            if (!dialog) return;
            const items = Array.from(dialog.querySelectorAll('a[href], button, input'))
                .filter((el) => !el.disabled && el.tabIndex >= 0 && el.offsetParent !== null);
            if (!items.length) return;
            const head = items[0];
            const last = items[items.length - 1];
            const at = document.activeElement;
            if (event.shiftKey && (at === head || !dialog.contains(at) || at.hasAttribute('data-panel-title'))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && at === last) {
                event.preventDefault();
                head.focus();
            }
        },
    }));
}
