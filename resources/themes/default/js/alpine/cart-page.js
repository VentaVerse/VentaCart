// The cart page: ticking lines, quantities, removals, the variation window and
// the groups an extension splits the lines into. Every line's state comes from
// the server; each change is sent, and the page then draws the server's answer.

const OFF = ['out', 'variation', 'gone'];

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

export default function register(Alpine) {
    Alpine.data('cartPage', (config = {}) => ({
        lines: config.lines || [],
        subtotal: Number(config.subtotal) || 0,
        groups: config.groups || null,
        checkoutUrl: config.checkoutUrl || '/checkout',
        stockWarning: '',
        live: '',
        flashId: null,
        sheet: null,
        sheetReturn: null,
        // Writes go out one after another, so answers arrive in the order
        // the shopper acted and the last answer is the cart as it stands.
        queue: Promise.resolve(),
        // Kept from init: a method may finish after the element that called
        // it is gone (the window's Confirm button), and magics like $root
        // are worked out from that element.
        rootEl: null,

        init() {
            this.rootEl = this.$el;
        },

        sheetDialog() {
            return this.rootEl?.querySelector('[data-cart-sheet]') || null;
        },

        // ---------- what the page shows ----------

        isOff(line) {
            return OFF.includes(line.state);
        },

        get activeLines() {
            return this.lines.filter((l) => !this.isOff(l));
        },

        get offLines() {
            return this.lines.filter((l) => this.isOff(l));
        },

        get tickable() {
            return this.lines.filter((l) => l.selectable);
        },

        get count() {
            return this.lines.filter((l) => l.selected).length;
        },

        get allChecked() {
            return this.tickable.length > 0 && this.tickable.every((l) => l.selected);
        },

        get allMixed() {
            return this.count > 0 && !this.allChecked;
        },

        get canCheckout() {
            return this.count > 0;
        },

        // A group's lines in the cart's order, those that cannot be bought last.
        linesOf(group) {
            const byId = new Map(this.lines.map((l) => [l.id, l]));
            const lines = group.lines.map((id) => byId.get(id)).filter(Boolean);

            return lines.filter((l) => !this.isOff(l)).concat(lines.filter((l) => this.isOff(l)));
        },

        shownGroups() {
            return (this.groups || []).filter((g) => this.linesOf(g).length > 0);
        },

        // Lines no group took get a heading only beside other groups.
        groupTitle(group) {
            return group.label || (this.shownGroups().length > 1 ? 'Other items' : '');
        },

        groupTickable(group) {
            return this.linesOf(group).filter((l) => l.selectable);
        },

        groupChecked(group) {
            const lines = this.groupTickable(group);
            return lines.length > 0 && lines.every((l) => l.selected);
        },

        groupMixed(group) {
            const lines = this.groupTickable(group);
            return lines.some((l) => l.selected) && !this.groupChecked(group);
        },

        // Every line in the order it is read, for moving focus after a removal.
        readingOrder() {
            if (this.groups && this.groups.length) {
                return this.shownGroups().flatMap((g) => this.linesOf(g));
            }
            return this.activeLines.concat(this.offLines);
        },

        plusDisabled(line) {
            return line.max !== null && line.max !== undefined && line.quantity >= line.max;
        },

        // ---------- talking to the server ----------

        enqueue(task) {
            const run = this.queue.then(task, task);
            this.queue = run.catch(() => {});
            return run;
        },

        async send(url, method, body) {
            const resp = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: body === undefined ? undefined : JSON.stringify(body),
            });
            let data = {};
            try {
                data = await resp.json();
            } catch {
                data = {};
            }
            return { ok: resp.ok, status: resp.status, data };
        },

        apply(data) {
            const lines = Array.isArray(data.lines) ? data.lines : (Array.isArray(data.items) ? data.items : null);
            if (lines) this.lines = lines;
            if (data.subtotal !== undefined) this.subtotal = Number(data.subtotal) || 0;
            if (data.groups !== undefined) this.groups = data.groups;
            if (data.count !== undefined) {
                window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: data.count, subtotal: data.subtotal } }));
            }
        },

        // When a write fails the page draws the cart as the server has it.
        async resync() {
            try {
                const resp = await fetch('/cart/mini', { headers: { 'Accept': 'application/json' } });
                this.apply(await resp.json());
            } catch {
                // What is on the page stays.
            }
        },

        announce(message) {
            this.live = '';
            setTimeout(() => { this.live = message; }, 30);
        },

        focusKey(key) {
            this.$nextTick(() => {
                const el = this.rootEl?.querySelector(`[data-fk="${key}"]`);
                if (el && !el.disabled) {
                    el.focus();
                } else if (el && key.startsWith('plus-')) {
                    // The plus button at the stock limit hands focus to its row's minus.
                    this.rootEl?.querySelector(`[data-fk="${key.replace(/^plus-/, 'minus-')}"]`)?.focus();
                }
            });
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

        // ---------- ticking ----------

        select(ids, selected) {
            if (!ids.length) return Promise.resolve();
            this.lines.forEach((l) => { if (ids.includes(l.id) && l.selectable) l.selected = selected; });

            return this.enqueue(async () => {
                const { ok, data } = await this.send('/cart/selection', 'PATCH', { items: ids, selected });
                if (ok && data.success) this.apply(data);
                else await this.resync();
            });
        },

        tick(line, checked) {
            return this.select([line.id], checked);
        },

        toggleAll() {
            return this.select(this.tickable.map((l) => l.id), !this.allChecked);
        },

        toggleGroup(group) {
            return this.select(this.groupTickable(group).map((l) => l.id), !this.groupChecked(group));
        },

        // ---------- quantities ----------

        setQty(line, value) {
            let qty = Math.floor(Number(value));
            if (!Number.isFinite(qty) || qty < 1) qty = 1;
            // Raising stops at what is left; a line already over it can only come down.
            if (line.max !== null && line.max !== undefined && qty > line.max && qty > line.quantity) {
                qty = Math.max(line.quantity, line.max);
            }
            line.quantity = qty;
            line.line_total = Math.round(line.price * qty * 100) / 100;

            return this.enqueue(async () => {
                this.stockWarning = '';
                const { ok, data } = await this.send(`/cart/${line.id}`, 'PATCH', { quantity: qty });
                if (!ok || !data.success) {
                    await this.resync();
                    return;
                }
                this.apply(data);
                if (data.stock_warning) {
                    this.stockWarning = data.stock_warning;
                    setTimeout(() => { this.stockWarning = ''; }, 5000);
                }
            });
        },

        step(line, delta) {
            if (delta < 0 && line.quantity <= 1) return Promise.resolve();
            if (delta > 0 && this.plusDisabled(line)) return Promise.resolve();
            return this.setQty(line, line.quantity + delta);
        },

        // ---------- removing ----------

        remove(line) {
            const order = this.readingOrder().map((l) => l.id);
            const at = order.indexOf(line.id);
            const next = order[at + 1] ?? order[at - 1] ?? null;
            const name = line.name;

            return this.enqueue(async () => {
                const { ok, data } = await this.send(`/cart/${line.id}`, 'DELETE');
                if (!ok || !data.success) {
                    await this.resync();
                    return;
                }
                this.apply(data);
                if (!this.lines.length) {
                    window.location.reload();
                    return;
                }
                this.announce(`Removed ${name}`);
                if (next !== null) this.focusKey(`remove-${next}`);
            });
        },

        // ---------- checkout ----------

        async checkout() {
            if (!this.canCheckout) return;
            await this.queue;
            if (this.canCheckout) window.location.href = this.checkoutUrl;
        },

        // ---------- the variation window ----------

        async openVariations(line, trigger) {
            this.sheetReturn = trigger?.getAttribute('data-fk') || null;
            let resp;
            try {
                resp = await fetch(`/cart/${line.id}/variations`, { headers: { 'Accept': 'application/json' } });
            } catch {
                return;
            }
            const body = await resp.json().catch(() => ({}));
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
