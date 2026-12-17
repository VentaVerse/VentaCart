// The cart page: quantities, removals, and the groups an extension splits the lines into.
export default function register(Alpine) {
    Alpine.data('cartPage', (initialItems, initialSubtotal, initialOutOfStockIds, initialUnavailableIds, initialGroups = null) => ({
        items: initialItems || [],
        subtotal: initialSubtotal || 0,
        outOfStockIds: initialOutOfStockIds || [],
        unavailableIds: initialUnavailableIds || [],
        stockWarning: '',
        groups: initialGroups || [],
        groupsTurn: 0,

        linesOf(group) {
            return this.items.filter(i => !i._removed && group.lines.includes(i.id));
        },

        shownGroups() {
            return this.groups.filter(g => this.linesOf(g).length > 0);
        },

        // Lines no group took get a heading only beside other groups.
        groupTitle(group) {
            return group.label || (this.shownGroups().length > 1 ? 'Other items' : '');
        },

        // What a group says about shipping may depend on its lines, so it is
        // read again after a change. Only the latest answer counts, and only
        // one that still has a place for every line on the page.
        async refreshGroups() {
            if (!this.groups.length) return;
            const turn = ++this.groupsTurn;
            try {
                const resp = await fetch('/cart/mini', { headers: { 'Accept': 'application/json' } });
                const { groups } = await resp.json();
                if (turn !== this.groupsTurn || !Array.isArray(groups)) return;
                const placed = new Set(groups.flatMap(g => g.lines));
                if (this.items.every(i => i._removed || placed.has(i.id))) this.groups = groups;
            } catch {
                // The groups already on the page stay.
            }
        },
    
        recalcSubtotal() {
            this.subtotal = this.items
                .filter(i => !i._removed)
                .reduce((sum, i) => sum + (i.price * i.quantity), 0);
        },
    
        async setQty(item, val) {
            const qty = Math.max(1, parseInt(val) || 1);
            item.quantity = qty;
            this.recalcSubtotal();
            await this.syncQty(item);
        },
    
        async increment(item) {
            item.quantity++;
            this.recalcSubtotal();
            await this.syncQty(item);
        },
    
        async decrement(item) {
            if (item.quantity <= 1) return;
            item.quantity--;
            this.recalcSubtotal();
            await this.syncQty(item);
        },
    
        async syncQty(item) {
            this.stockWarning = '';
            const resp = await fetch(`/cart/${item.id}`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ quantity: item.quantity }),
            });
            const data = await resp.json();
            if (data.success) {
                if (data.price != null) item.price = parseFloat(data.price);
                if (data.stock_warning) {
                    this.stockWarning = data.stock_warning;
                    item.quantity = data.quantity;
                    this.recalcSubtotal();
                    setTimeout(() => { this.stockWarning = ''; }, 5000);
                }
                this.subtotal = parseFloat(data.subtotal);
                window.dispatchEvent(new CustomEvent('cart-updated', {
                    detail: { count: data.count, subtotal: data.subtotal }
                }));
                await this.refreshGroups();
            }
        },
    
        async removeItem(item) {
            item._removed = true;
            // A removed line no longer holds checkout back.
            this.outOfStockIds = this.outOfStockIds.filter(id => id !== item.id);
            this.unavailableIds = this.unavailableIds.filter(id => id !== item.id);
            this.recalcSubtotal();
    
            const resp = await fetch(`/cart/${item.id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'Accept': 'application/json',
                },
            });
            const data = await resp.json();
            if (data.success) {
                window.dispatchEvent(new CustomEvent('cart-updated', {
                    detail: { count: data.count, subtotal: data.subtotal }
                }));
            }
    
            // If all items removed, reload to show empty state
            if (this.items.every(i => i._removed)) {
                window.location.reload();
                return;
            }
            if (data.success) await this.refreshGroups();
        }
    }));
}
