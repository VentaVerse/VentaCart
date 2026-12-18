// Product page buying: variants, quantity tiers, add to cart, back in stock requests.
import { add, added, notify } from '../cart/store.js';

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
        pending: 0,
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
            this.message = '';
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
    
        // Two quick presses add two: each is sent, one after the other.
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

            const opener = this.$el;
            const name = [config.name || '', this.activeVariant?.label || ''].filter(Boolean).join(', ');
            this.message = '';
            // The button shows it is working while any add is on its way.
            this.pending += 1;
            let result;
            try {
                result = await add({
                    productId: this.productId,
                    quantity: this.quantity,
                    variantId: this.activeVariant?.variant_id || null,
                });
            } finally {
                this.pending -= 1;
            }

            if (result.ok) added(result.data, opener);
            else notify(result.message, name, opener);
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
