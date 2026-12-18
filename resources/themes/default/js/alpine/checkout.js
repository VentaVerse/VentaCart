// Checkout: address, shipping, payment and review, through core's checkout endpoints.
export default function register(Alpine) {
    Alpine.data('checkoutWizard', (addresses, defaultAddressId, items, subtotal, shippingMethods, paymentMethods, countries, customerName = {}, shippingMessage = '') => ({
        step: 1,
        addresses,
        items,
        subtotal,
        shippingMethods,
        paymentMethods,
        countries,
        customerName,
        selectedAddressId: defaultAddressId,
        // Only a key the server quoted: with no delivery option there is nothing to choose.
        selectedShipping: shippingMethods[0]?.key || '',
        // Why there is no delivery option for the chosen address, as the server words it.
        shippingMessage: shippingMessage || '',
        shippingAsked: 0,
        selectedPayment: paymentMethods[0]?.key || '',
        differentBilling: false,
        showNewAddressForm: addresses.length === 0,
        editingAddress: null,
        savingAddress: false,
        addressErrors: [],
        placing: false,
        showConfirmModal: false,
        comment: '',
        courierComment: '',
        stockWarning: '',
        couponCode: '',
        couponDiscount: 0,
        couponFreeShipping: false,
        couponInput: '',
        couponLoading: false,
        couponRemoving: false,
        couponError: '',
        creditBalance: 0,
        // Quantity changes in the summary: how many are on their way, the
        // quantity last asked for per line, the quantity the server last
        // confirmed per line, and the lines being removed.
        qtySaving: 0,
        qtyWant: {},
        qtyKnown: {},
        qtyChanged: false,
        qtyQueue: Promise.resolve(),
        removingItems: [],
        qrOpen: false,
        qrSrc: '',
        qrName: '',
        billing: { first_name: customerName.firstName || '', last_name: customerName.lastName || '', address_1: '', city: '', district: '', barangay: '', state: '', postcode: '', country_id: '', phone: '' },
        newAddr: { first_name: customerName.firstName || '', last_name: customerName.lastName || '', address_1: '', city: '', district: '', barangay: '', state: '', postcode: '', country_id: '', phone: '' },
    
        get selectedShippingMethod() {
            return this.shippingMethods.find(m => m.key === this.selectedShipping) || null;
        },
    
        get selectedAddress() {
            return this.addresses.find(a => a.id === this.selectedAddressId) || {};
        },
    
        get selectedPaymentMethod() {
            return this.paymentMethods.find(m => m.key === this.selectedPayment) || {};
        },
    
        get shippingCost() {
            const method = this.shippingMethods.find(m => m.key === this.selectedShipping);
            return method ? method.cost : 0;
        },
    
        get effectiveShippingCost() {
            if (this.couponFreeShipping) return 0;
            return this.shippingCost;
        },
    
        get total() {
            return Math.max(0, this.subtotal + this.effectiveShippingCost - this.couponDiscount);
        },
    
        // Store credit (set by the extension's composer when the signed-in
        // customer holds a balance; stays 0 otherwise). Mirrors the server
        // pipeline: credit covers what is left AFTER the coupon.
        get creditApplied() {
            return Math.min(this.creditBalance || 0, this.total);
        },
    
        get payableTotal() {
            return Math.max(0, this.total - this.creditApplied);
        },
    
        // An address with no delivery option cannot go on to payment: the order could not be placed.
        get noDeliveryOption() {
            return !!this.selectedAddressId && !this.loadingShipping && !this.selectedShippingMethod;
        },

        get canContinue() {
            return !!this.selectedAddressId && !this.loadingShipping && !!this.selectedShippingMethod;
        },

        goToStep(n) {
            if (n === 2 && !this.canContinue) return;
            this.step = n;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
    
        loadingShipping: false,
    
        selectAddress(id) {
            if (this.selectedAddressId !== id) {
                this.selectedAddressId = id;
                this.refreshShippingRates();
            }
        },
    
        // Only the latest request counts, so a slow answer for an address the shopper
        // already left cannot replace the options for the one now chosen.
        async refreshShippingRates() {
            if (!this.selectedAddressId) return;
            const asked = ++this.shippingAsked;
            this.loadingShipping = true;
            let methods = [];
            let message = '';
            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
                const res = await fetch('/checkout/shipping-rates', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ address_id: this.selectedAddressId })
                });
                const data = await res.json().catch(() => ({}));
                // A refused request (asked too often, say) offers nothing, with the try-again wording below.
                if (res.ok && Array.isArray(data.methods)) {
                    methods = data.methods;
                    message = data.message || '';
                }
            } catch (e) {
                console.error('Failed to fetch shipping rates', e);
            }
            if (asked !== this.shippingAsked) return;

            this.shippingMethods = methods;
            if (!methods.some((m) => m.key === this.selectedShipping)) {
                this.selectedShipping = methods[0]?.key || '';
            }
            this.shippingMessage = methods.length ? '' : (message || 'We could not get delivery options for this address right now. Please try again in a few minutes.');
            this.loadingShipping = false;
            // Options can disappear on the payment step (a quantity change, say): back to the address.
            if (!methods.length && this.step === 2) this.goToStep(1);
        },
    
        openNewAddressForm() {
            this.editingAddress = null;
            this.newAddr = { first_name: this.customerName.firstName || '', last_name: this.customerName.lastName || '', address_1: '', city: '', district: '', barangay: '', state: '', postcode: '', country_id: '', phone: '' };
            this.showNewAddressForm = true;
        },
    
        editAddress(addr) {
            this.editingAddress = addr;
            this.newAddr = {
                first_name: addr.first_name || '',
                last_name: addr.last_name || '',
                address_1: addr.address_1 || '',
                city: addr.city || '',
                district: addr.district || '',
                barangay: addr.barangay || '',
                state: addr.state || '',
                postcode: addr.postcode || '',
                country_id: String(addr.country_id || ''),
                phone: addr.phone || '',
            };
            this.showNewAddressForm = true;
        },
    
        cancelAddressForm() {
            this.showNewAddressForm = false;
            this.editingAddress = null;
            this.newAddr = { first_name: this.customerName.firstName || '', last_name: this.customerName.lastName || '', address_1: '', city: '', district: '', barangay: '', state: '', postcode: '', country_id: '', phone: '' };
        },
    
        async saveNewAddress() {
            this.savingAddress = true;
            this.addressErrors = [];
            try {
                const body = { ...this.newAddr };
                if (!this.editingAddress) {
                    body.is_default = this.addresses.length === 0 ? 1 : 0;
                }
                const url = this.editingAddress
                    ? `/account/addresses/${this.editingAddress.id}`
                    : '/checkout/address';
                const method = this.editingAddress ? 'PUT' : 'POST';
                const res = await fetch(url, {
                    method,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });
                const data = await res.json();
    
                if (!res.ok) {
                    if (data.errors) {
                        this.addressErrors = Object.values(data.errors).flat();
                    } else if (data.message) {
                        this.addressErrors = [data.message];
                    } else {
                        this.addressErrors = ['Failed to save address. Please check all required fields.'];
                    }
                    this.savingAddress = false;
                    return;
                }
    
                if (data.success || data.addresses) {
                    this.addresses = data.addresses || this.addresses;
                    if (data.address) {
                        this.selectedAddressId = data.address.id;
                    }
                    this.showNewAddressForm = false;
                    this.editingAddress = null;
                    this.addressErrors = [];
                    this.newAddr = { first_name: this.customerName.firstName || '', last_name: this.customerName.lastName || '', address_1: '', city: '', district: '', barangay: '', state: '', postcode: '', country_id: '', phone: '' };
                    this.refreshShippingRates();
                }
            } catch (e) {
                this.addressErrors = ['A network error occurred. Please try again.'];
                console.error('Save address failed:', e);
            }
            this.savingAddress = false;
        },
    
        isItemUpdating(item) {
            return Object.prototype.hasOwnProperty.call(this.qtyWant, item.id);
        },

        isRemovingItem(item) {
            return this.removingItems.includes(item.id);
        },

        // A press counts from the quantity last asked for, which the line
        // shows at once, so two quick presses on + add two. Writes are sent
        // one after another and a line's older wish is skipped once a newer
        // one waits, so the server ends on the last quantity asked for.
        updateItemQty(item, newQty) {
            if (this.isRemovingItem(item)) return Promise.resolve();
            newQty = parseInt(newQty) || 0;
            if (newQty < 1) {
                if (!confirm('Remove this item from cart?')) return Promise.resolve();
                newQty = 0;
            }
            if (!Object.prototype.hasOwnProperty.call(this.qtyKnown, item.id)) this.qtyKnown[item.id] = item.quantity;
            if (newQty === 0) this.removingItems = [...this.removingItems, item.id];
            else item.quantity = newQty;
            this.qtyWant[item.id] = newQty;
            this.qtySaving += 1;

            const run = this.qtyQueue
                .then(() => this.sendItemQty(item, newQty))
                .catch((e) => console.error('Failed to update quantity', e))
                .finally(() => {
                    this.qtySaving -= 1;
                    if (this.qtySaving === 0 && this.qtyChanged) {
                        this.qtyChanged = false;
                        this.refreshShippingRates();
                    }
                });
            this.qtyQueue = run;
            return run;
        },

        async sendItemQty(item, qty) {
            const latest = () => this.qtyWant[item.id] === qty;
            if (!latest()) return;
            const settle = () => { if (latest()) delete this.qtyWant[item.id]; };
            let data = {};
            try {
                const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
                const res = await fetch(`/cart/${item.id}`, {
                    method: 'PATCH',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ quantity: qty })
                });
                data = await res.json().catch(() => ({}));
            } catch (e) {
                data = {};
            }

            if (!data.success) {
                // The line goes back to what the server still has.
                if (latest()) {
                    if (qty === 0) this.removingItems = this.removingItems.filter((id) => id !== item.id);
                    item.quantity = this.qtyKnown[item.id];
                    this.showStockWarning(data.message || 'The quantity could not be changed. Please try again.');
                }
                settle();
                return;
            }

            this.qtyChanged = true;
            if (qty === 0) {
                this.items = this.items.filter((i) => i.id !== item.id);
                this.removingItems = this.removingItems.filter((id) => id !== item.id);
                if (this.items.length === 0) {
                    window.location.href = '/cart';
                    return;
                }
            } else {
                this.qtyKnown[item.id] = data.stock_warning && data.quantity != null ? Number(data.quantity) : qty;
                if (latest()) {
                    if (data.stock_warning) {
                        this.showStockWarning(data.stock_warning);
                        item.quantity = this.qtyKnown[item.id];
                    }
                    if (data.price != null) item.price = parseFloat(data.price);
                }
            }
            settle();
            this.subtotal = parseFloat(data.subtotal);
            window.dispatchEvent(new CustomEvent('cart-updated', { detail: { count: data.count, subtotal: data.subtotal, silent: true } }));
        },

        showStockWarning(message) {
            this.stockWarning = message;
            setTimeout(() => { if (this.stockWarning === message) this.stockWarning = ''; }, 5000);
        },

        async removeCheckoutItem(item) {
            await this.updateItemQty(item, 0);
        },

        async applyCoupon() {
            const code = this.couponInput.trim();
            if (!code || this.couponLoading) return;
            this.couponLoading = true;
            this.couponError = '';
            try {
                const res = await fetch('/checkout/coupon/apply', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ code }),
                });
                const data = await res.json();
                if (data.success) {
                    this.couponCode = data.coupon_code;
                    this.couponDiscount = parseFloat(data.discount);
                    this.couponFreeShipping = data.free_shipping || false;
                    this.couponInput = '';
                    this.couponError = '';
                    this.refreshShippingRates();
                } else {
                    this.couponError = data.message || 'Invalid coupon code.';
                }
            } catch (e) {
                this.couponError = 'Something went wrong. Please try again.';
                console.error('Apply coupon failed:', e);
            }
            this.couponLoading = false;
        },
    
        async removeCoupon() {
            if (this.couponRemoving) return;
            this.couponRemoving = true;
            try {
                await fetch('/checkout/coupon/remove', {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });
            } catch (e) {
                console.error('Remove coupon failed:', e);
            }
            this.couponRemoving = false;
            this.couponCode = '';
            this.couponDiscount = 0;
            this.couponFreeShipping = false;
            this.couponError = '';
            this.refreshShippingRates();
        },
    
        init() {
            // Coming back to this page with the browser's Back button (from a
            // payment page, say) can restore it exactly as it was left, with
            // the order already submitting. Let the shopper place again.
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    this.placing = false;
                }
            });
        },
    
        submitOrder() {
            // A quantity still being saved could change what the order holds.
            if (this.placing || this.qtySaving > 0 || !this.canContinue || !this.selectedPayment) return;
            this.showConfirmModal = true;
        },
    
        closeConfirmModal() {
            // Once the order is submitting, the dialog stays: closing it would
            // bring back a button that submits the same order again.
            if (this.placing) return;
            this.showConfirmModal = false;
        },
    
        // Submits once. A second click, or Enter pressed again, does nothing
        // while the first submit is on its way. This is only a courtesy: the
        // server places one order per cart however often it is asked.
        confirmOrder() {
            if (this.placing) return;
            this.placing = true;
            this.$refs.orderForm.submit();
        },
    }));
}
