// Product page buying: variants, quantity tiers, add to cart, back in stock requests.
export default function register(Alpine) {
    Alpine.data('addToCart', (config = {}) => ({
        productId: config.productId,
        hasVariants: config.hasVariants || false,
        variantMatrix: config.variantMatrix || {},
        basePrice: config.basePrice || 0,
        priceTiers: config.priceTiers || [],
        productPrice: config.productPrice || config.basePrice || 0,
        selectedValues: {},
        quantity: 1,
        loading: false,
        activeVariant: null,
        message: '',
        messageType: '',
        notifyModal: false,
        notifyName: config.customerName || '',
        notifyEmail: config.customerEmail || '',
        notifyLoading: false,
        notifyMessage: '',
        notifySuccess: false,
    
        get isOutOfStock() {
            if (!config.trackStock) return false;
            if (this.hasVariants) {
                if (this.activeVariant) return parseInt(this.activeVariant.quantity) <= 0;
                // Nothing picked yet: sold out when every variant on sale is, as
                // a product without variants is at 0. Otherwise one may be picked.
                const all = Object.values(this.variantMatrix || {});
                return all.length > 0 && all.every((v) => parseInt(v.quantity) <= 0);
            }
            return parseInt(config.productQuantity) <= 0;
        },
    
        // Deepest quantity tier whose threshold <= current quantity (current group).
        get activeTier() {
            if (!this.priceTiers || !this.priceTiers.length) return null;
            let best = null;
            for (const t of this.priceTiers) {
                if (t.qty <= this.quantity && (!best || t.qty > best.qty)) best = t;
            }
            return best;
        },
    
        get unitPrice() {
            const tier = this.activeTier;
            if (this.hasVariants && this.activeVariant) {
                const variantPrice = parseFloat(this.activeVariant.price);
                // The variant's upcharge over base must be measured from its REGULAR
                // price. activeVariant.price is already special-discounted by the
                // controller's ripple, so using it here subtracts the discount twice
                // (e.g. tier 240 + (240 − 350) = 130 instead of 240). regular_price
                // is the true variant price; this matches CartService::resolvePrice,
                // which uses the stored (regular) variant price as its base.
                const variantRegular = parseFloat(this.activeVariant.regular_price ?? variantPrice);
                if (tier) return tier.price + (variantRegular - this.productPrice);
                return variantPrice;
            }
            return tier ? tier.price : this.basePrice;
        },
    
        get displayPrice() {
            return this.unitPrice;
        },
    
        get totalPrice() {
            return this.unitPrice * this.quantity;
        },
    
        init() {
            // Initialize selected values for each variant type
            (config.variantTypes || []).forEach(type => {
                this.selectedValues[type.id] = '';
            });
        },
    
        selectValue(typeId, valueId) {
            this.selectedValues[typeId] = valueId;
            this.resolveVariant();
        },
    
        resolveVariant() {
            if (!this.hasVariants) return;
    
            // The page's matrix is keyed by value ids in numeric order, so the
            // key is built the same way. Ordering by option type instead missed
            // every combination whose value ids ran the other way.
            const key = Object.values(this.selectedValues)
                .filter(v => v !== '')
                .map(Number)
                .sort((a, b) => a - b)
                .join('_');
    
            this.activeVariant = this.variantMatrix[key] || null;
        },
    
        async submit() {
            if (this.isOutOfStock) return;
            if (this.hasVariants && Object.keys(this.variantMatrix || {}).length === 0) {
                this.message = 'This product is currently unavailable.';
                this.messageType = 'error';
                return;
            }
    
            if (this.hasVariants && !this.activeVariant) {
                this.message = Object.values(this.selectedValues).every(v => v !== '')
                    ? 'This combination is not available.'
                    : 'Please select all options';
                this.messageType = 'error';
                return;
            }
    
            this.loading = true;
            this.message = '';
    
            try {
                const resp = await fetch('/cart/add', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        product_id: this.productId,
                        quantity: this.quantity,
                        variant_id: this.activeVariant?.variant_id || null,
                    }),
                });
    
                const data = await resp.json();
    
                if (data.success) {
                    this.message = data.message;
                    this.messageType = 'success';
                    // Dispatch event to update cart badge in header
                    window.dispatchEvent(new CustomEvent('cart-updated', {
                        detail: { count: data.count, subtotal: data.subtotal }
                    }));
                    window.dispatchEvent(new CustomEvent('cart-added', {
                        detail: { name: config.name || '', image: config.image || '' }
                    }));
                } else {
                    this.message = data.message || 'Failed to add to cart';
                    this.messageType = 'error';
                }
            } catch (e) {
                this.message = 'Something went wrong';
                this.messageType = 'error';
            } finally {
                this.loading = false;
                setTimeout(() => { this.message = ''; }, 3000);
            }
        },
    
        async submitNotify() {
            this.notifyLoading = true;
            this.notifyMessage = '';
            try {
                const resp = await fetch('/notify-stock', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        product_id: this.productId,
                        variant_id: this.activeVariant?.variant_id || null,
                        name: this.notifyName,
                        email: this.notifyEmail,
                        'cf-turnstile-response': document.querySelector('#turnstile-notify [name="cf-turnstile-response"]')?.value
                            || document.querySelector('[name="cf-turnstile-response"]')?.value || '',
                    }),
                });
                const data = await resp.json();
                this.notifyMessage = data.message;
                this.notifySuccess = data.success !== false;
                if (this.notifySuccess) {
                    setTimeout(() => { this.notifyModal = false; }, 2000);
                }
            } catch (e) {
                this.notifyMessage = 'Something went wrong. Please try again.';
                this.notifySuccess = false;
            }
            this.notifyLoading = false;
        },
    }));
}
