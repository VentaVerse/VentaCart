// What the cart page and the cart panel share: the lines as core presents
// them, ticking, quantities and removing. Each change is sent through the
// cart's one queue and the component then draws the server's answer; an
// answer that another part of the page asked for is drawn too.

import * as cart from './store.js';
import { busy } from '../ui/busy.js';

let made = 0;

/** Joins component parts, keeping their getters as getters. */
export function mix(...parts) {
    const target = {};
    parts.forEach((part) => Object.defineProperties(target, Object.getOwnPropertyDescriptors(part)));
    return target;
}

export function cartLines(config = {}) {
    made += 1;

    return {
        uid: `cart-${made}`,
        lines: config.lines || [],
        subtotal: Number(config.subtotal) || 0,
        groups: config.groups || null,
        itemCount: Number(config.count) || 0,
        // Whether the lines are known yet; the panel learns them on first use.
        loaded: Array.isArray(config.lines),
        checkoutUrl: config.checkoutUrl || '/checkout',
        live: '',
        stockWarning: '',
        // Lines whose removal is on its way: shown dimmed, a second press does nothing.
        removing: [],
        // Checkout was pressed and the page is about to leave.
        leaving: false,
        // Kept from init: a method may finish after the element that called
        // it is gone, and magics like $root are worked out from that element.
        rootEl: null,

        initLines() {
            this.rootEl = this.$el;
            window.addEventListener('cart-updated', (e) => {
                const d = e.detail || {};
                if (d.source !== this.uid && Array.isArray(d.lines)) this.take(d);
            });
            // A page brought back from the browser's history can be pressed again.
            window.addEventListener('pageshow', (e) => { if (e.persisted) this.leaving = false; });
        },

        // ---------- what is shown ----------

        isOff(line) {
            return cart.isOff(line);
        },

        get activeLines() {
            return this.lines.filter((l) => !cart.isOff(l));
        },

        get offLines() {
            return this.lines.filter((l) => cart.isOff(l));
        },

        get tickable() {
            return this.lines.filter((l) => l.selectable);
        },

        get count() {
            return cart.tickedCount(this.lines);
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

        linesOf(group) {
            return cart.linesOf(group, this.lines);
        },

        shownGroups() {
            return cart.shownGroups(this.groups, this.lines);
        },

        groupTitle(group) {
            return cart.groupTitle(group, this.groups, this.lines);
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

        readingOrder() {
            return cart.readingOrder(this.lines, this.groups);
        },

        plusDisabled(line) {
            return cart.plusDisabled(line);
        },

        // ---------- the server's answer ----------

        enqueue(task) {
            return cart.enqueue(task);
        },

        send(url, method, body) {
            return cart.send(url, method, body);
        },

        /** Draws an answer without telling anyone. */
        take(data) {
            const lines = Array.isArray(data.lines) ? data.lines : (Array.isArray(data.items) ? data.items : null);
            if (lines) {
                this.lines = lines;
                this.loaded = true;
            }
            if (data.subtotal !== undefined) this.subtotal = Number(data.subtotal) || 0;
            if (data.groups !== undefined) this.groups = data.groups;
            if (data.count !== undefined) this.itemCount = Number(data.count) || 0;
            this.afterTake();
            if (lines && !lines.length) this.emptied();
        },

        /** Runs after every answer is drawn. */
        afterTake() {},

        /** Draws an answer and tells the rest of the page. */
        apply(data) {
            this.take(data);
            cart.publish(data, this.uid);
        },

        // The cart drawn as the server has it. Run inside the queue: after a
        // write that failed, or as a turn of its own.
        async resync() {
            const { ok, data } = await cart.send('/cart/mini');
            if (ok && data.count !== undefined) this.apply(data);
        },

        /** The cart became empty. */
        emptied() {},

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

        /** Shown with the line until it is drawn again; the line's total comes from the server. */
        stockNote(message) {
            this.stockWarning = message;
        },

        setQty(line, value) {
            if (this.isRemoving(line)) return Promise.resolve();
            const qty = cart.clampQty(line, value);
            line.quantity = qty;

            return this.enqueue(async () => {
                this.stockNote('');
                const { ok, data } = await this.send(`/cart/${line.id}`, 'PATCH', { quantity: qty });
                if (!ok || !data.success) {
                    await this.resync();
                    return;
                }
                this.apply(data);
                if (data.stock_warning) {
                    this.stockNote(data.stock_warning);
                    setTimeout(() => { if (this.stockWarning === data.stock_warning) this.stockNote(''); }, 5000);
                }
            });
        },

        step(line, delta) {
            if (delta < 0 && line.quantity <= 1) return Promise.resolve();
            if (delta > 0 && this.plusDisabled(line)) return Promise.resolve();
            return this.setQty(line, line.quantity + delta);
        },

        // ---------- checkout ----------

        /**
         * Goes to the checkout once every change still being saved is
         * answered, so the checkout page never shows a line the order will
         * not contain. A click with a modifier key is left to the browser.
         * The pressed button shows it is working from the press until the
         * page leaves, and a second press does nothing.
         */
        async checkout(event = null) {
            if (event && (event.button > 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) return;
            event?.preventDefault();
            if (!this.canCheckout || this.leaving) return;
            // Read now: an event's currentTarget is gone once the handler has awaited.
            const button = event?.currentTarget || null;
            this.leaving = true;
            busy(button, true);
            await cart.idle();
            if (this.canCheckout) {
                window.location.href = this.checkoutUrl;
                return;
            }
            this.leaving = false;
            busy(button, false);
        },

        // ---------- removing ----------

        /** The order focus follows after a removal; a component may draw its lines in another order. */
        shownOrder() {
            return this.readingOrder();
        },

        isRemoving(line) {
            return this.removing.includes(line.id);
        },

        remove(line) {
            if (this.isRemoving(line)) return Promise.resolve();
            this.removing = [...this.removing, line.id];
            const order = this.shownOrder().map((l) => l.id);
            const at = order.indexOf(line.id);
            const next = order[at + 1] ?? order[at - 1] ?? null;
            const name = line.name;

            return this.enqueue(async () => {
                try {
                    const { ok, data } = await this.send(`/cart/${line.id}`, 'DELETE');
                    if (!ok || !data.success) {
                        // The line comes back as the server still has it.
                        await this.resync();
                        return;
                    }
                    this.apply(data);
                    this.announce(`Removed ${name}`);
                    if (this.lines.length && next !== null) this.focusKey(`remove-${next}`);
                } finally {
                    this.removing = this.removing.filter((id) => id !== line.id);
                }
            });
        },
    };
}
