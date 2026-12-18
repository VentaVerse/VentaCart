// The cart page: ticking lines, quantities, removals, the variation window and
// the groups an extension splits the lines into. Every line's state comes from
// the server; each change is sent, and the page then draws the server's answer.
// What it shares with the cart panel is in ../cart/lines.js.

import { cartLines, mix } from '../cart/lines.js';

export default function register(Alpine) {
    Alpine.data('cartPage', (config = {}) => mix(cartLines(config), {
        flashId: null,
        sheet: null,
        sheetReturn: null,
        // The line whose variation window is being fetched; its button shows it is working.
        opening: null,

        init() {
            this.initLines();
            // Brought back from the browser's history: the page may be older than the cart.
            if (performance.getEntriesByType?.('navigation')[0]?.type === 'back_forward') this.enqueue(() => this.resync());
            window.addEventListener('pageshow', (e) => { if (e.persisted) this.enqueue(() => this.resync()); });
        },

        sheetDialog() {
            return this.rootEl?.querySelector('[data-cart-sheet]') || null;
        },

        // The page's empty cart is drawn by the server.
        emptied() {
            window.location.reload();
        },

        flash(id) {
            this.flashId = id;
            this.$nextTick(() => {
                const row = this.rootEl?.querySelector(`[data-line="${id}"]`);
                if (row) {
                    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    row.scrollIntoView({ block: 'nearest', behavior: smooth ? 'smooth' : 'auto' });
                }
            });
            setTimeout(() => { if (this.flashId === id) this.flashId = null; }, 1400);
        },

        // ---------- the variation window ----------

        async openVariations(line, trigger) {
            if (this.opening !== null || this.sheet) return;
            this.sheetReturn = trigger?.getAttribute('data-fk') || null;
            this.opening = line.id;
            let resp;
            let body;
            try {
                resp = await fetch(`/cart/${line.id}/variations`, { headers: { 'Accept': 'application/json' } });
                body = await resp.json().catch(() => ({}));
            } catch {
                return;
            } finally {
                this.opening = null;
            }
            if (!resp.ok || !body.success) {
                await this.resync();
                return;
            }

            const data = body.data;
            const sel = {};
            data.types.forEach((type) => {
                const value = type.values.find((v) => data.current.includes(v.id));
                if (value) sel[type.id] = value.id;
            });
            this.sheet = { lineId: line.id, data, sel, saving: false, error: '' };

            await this.$nextTick();
            const dialog = this.sheetDialog();
            if (!dialog) return;
            if (!dialog.open) dialog.showModal();
            document.documentElement.classList.add('has-sheet');
            const first = dialog.querySelector('input:checked:not(:disabled)')
                || dialog.querySelector('input:not(:disabled)')
                || dialog.querySelector('[data-sheet-close]');
            first?.focus();
        },

        closeSheet(focusKey = null) {
            const dialog = this.sheetDialog();
            if (dialog?.open) dialog.close();
            document.documentElement.classList.remove('has-sheet');
            this.sheet = null;
            const key = focusKey || this.sheetReturn;
            this.sheetReturn = null;
            if (key) this.focusKey(key);
        },

        choose(typeId, valueId) {
            if (!this.sheet) return;
            this.sheet.sel = { ...this.sheet.sel, [typeId]: valueId };
            this.sheet.error = '';
        },

        isChosen(typeId, valueId) {
            return !!this.sheet && this.sheet.sel[typeId] === valueId;
        },

        chosenName(type) {
            const value = type.values.find((v) => this.isChosen(type.id, v.id));
            return value ? value.name : '';
        },

        // A value can be picked when a variation in stock carries it together with the other current choices.
        valueAvailable(typeId, valueId) {
            if (!this.sheet) return false;
            const { data, sel } = this.sheet;
            return data.variants.some((variant) => variant.stock !== 'out'
                && variant.values.includes(valueId)
                && data.types.every((type) => type.id === typeId || !sel[type.id] || variant.values.includes(sel[type.id])));
        },

        get sheetVariant() {
            if (!this.sheet) return null;
            const { data, sel } = this.sheet;
            if (!data.types.every((type) => sel[type.id])) return null;
            const wanted = data.types.map((type) => sel[type.id]);
            return data.variants.find((variant) => wanted.every((id) => variant.values.includes(id))) || null;
        },

        get sheetStock() {
            if (!this.sheet) return { level: 'none', text: '' };
            const open = this.sheet.data.types.find((type) => !this.sheet.sel[type.id]);
            if (open) return { level: 'none', text: `Choose a ${open.name.toLowerCase()}` };
            const variant = this.sheetVariant;
            if (!variant || variant.stock === 'out') return { level: 'out', text: 'Out of stock' };
            if (variant.stock === 'low') return { level: 'low', text: `Only ${variant.left} left` };
            return { level: 'in', text: 'In stock' };
        },

        get sheetPrice() {
            const variant = this.sheetVariant;
            if (variant) return variant.price;
            const line = this.sheet && this.lines.find((l) => l.id === this.sheet.lineId);
            return line ? line.price : 0;
        },

        get sheetImage() {
            if (!this.sheet) return null;
            return this.sheetVariant?.image_url || this.sheet.data.image_url;
        },

        get canConfirm() {
            const variant = this.sheetVariant;
            return !!variant && variant.stock !== 'out' && !this.sheet.saving;
        },

        async confirmSheet() {
            if (!this.canConfirm) return;
            const sheet = this.sheet;
            const variant = this.sheetVariant;
            const current = this.lines.find((l) => l.id === sheet.lineId);
            if (current && sheet.data.line.variant_id === variant.id) {
                this.closeSheet();
                return;
            }
            sheet.saving = true;

            await this.enqueue(async () => {
                const { ok, data } = await this.send(`/cart/${sheet.lineId}/variation`, 'PATCH', { variant_id: variant.id });
                if (!ok || !data.success) {
                    sheet.saving = false;
                    sheet.error = data.message || data.errors?.variant_id?.[0] || 'Please try again.';
                    return;
                }
                this.apply(data);
                const id = data.line_id;
                this.announce(data.merged ? 'Merged with the same item already in your cart' : `Changed to ${variant.label}`);
                this.closeSheet(`var-${id}`);
                this.flash(id);
            });
        },

        // The window keeps Tab inside itself.
        trapTab(event) {
            const dialog = this.sheetDialog();
            if (!dialog) return;
            const items = Array.from(dialog.querySelectorAll('button, input, a[href]')).filter((el) => !el.disabled
                && el.offsetParent !== null
                && !(el.type === 'radio' && !el.checked && dialog.querySelector(`input[name="${el.name}"]:checked:not(:disabled)`)));
            if (!items.length) return;
            const first = items[0];
            const last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        },
    }));
}
