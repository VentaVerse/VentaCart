// The order form (new order and edit). One Alpine component, orderForm, which this script defines
// before Alpine starts. The page's starting values come from the order-form-data block.
//
// It picks the customer (or starts a new one), adds catalog and custom lines priced for the
// customer's group, fills the address lists from the country's address provider or its zones,
// asks the server which shipping methods reach the address for these lines and this group, and
// then which payment methods the chosen shipping method allows. The coupon is checked by the
// coupons extension's endpoint, when that extension is on.
//
// An amount the form worked out follows what it was worked out from: a line's price follows its
// quantity and the customer's group, the coupon's discount follows the lines and the customer, and
// the shipping cost follows its method's quote. An amount that was typed, and every amount of a
// saved order nobody has changed yet, stays as it is.

import { withSaved } from '../admin/saved-place.js';

function pageData() {
    const block = document.getElementById('order-form-data');
    if (!block) return {};
    try {
        return JSON.parse(block.textContent || '{}');
    } catch (e) {
        return {};
    }
}

function emptyAddress() {
    return { first_name: '', last_name: '', country_id: '', state: '', city: '', district: '', barangay: '', address_1: '', postcode: '', phone: '' };
}

function emptyLists() {
    return { zones: [], provinces: [], cities: [], districts: [], barangays: [], hasProvider: false };
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

async function postJson(url, body) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json', 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
    });
    return res.json();
}

async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    return res.json();
}

// One of the address lists: empty when it cannot be loaded, so the saved address still shows.
async function getPlaces(url) {
    try {
        const places = await getJson(url);
        return Array.isArray(places) ? places : [];
    } catch (e) {
        return [];
    }
}

const PRICES_FAILED = 'The prices could not be updated for the new quantity. Check them before you save.';

// Two amounts are the same when they agree to the cent. A blank one is no amount.
function sameAmount(a, b) {
    return a != null && b != null && a !== '' && Math.round(parseFloat(a) * 100) === Math.round(parseFloat(b) * 100);
}

function orderForm() {
    const data = pageData();
    const customer = data.customer || {};
    const urls = data.urls || {};
    const symbol = data.storeSymbol || '';
    const amount = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // What the discount and the shipping quote were last worked out from, and the checks under way.
    // A check that a later one has overtaken is dropped when it answers.
    let pricesTurn = 0;
    let pricesUnderWay = false;
    let pricesRun = Promise.resolve();
    let couponFor = null;
    let couponTurn = 0;
    let couponRun = Promise.resolve();
    let shippingFor = null;
    let shippingTurn = 0;
    let paymentsTurn = 0;
    let shippingRun = Promise.resolve();
    let quotedCost = null;
    let opened = false;
    let opening = Promise.resolve();
    let holding = false;

    return {
        storeId: '1',
        items: Array.isArray(data.items) ? data.items : [],
        shippingCost: Number(data.shippingCost) || 0,
        kept: Number(data.kept) || 0,

        // Customer
        customerId: customer.id || '',
        customerFirstName: customer.firstName || '',
        customerLastName: customer.lastName || '',
        customerEmail: customer.email || '',
        customerPhone: customer.phone || '',
        customerSearch: '',
        customerResults: [],
        customerDropdownOpen: false,
        isNewCustomer: !!customer.isNew,
        // A saved order nobody's account is linked to: imported, or its customer was deleted.
        noCustomer: !!data.noCustomer,
        customerAddresses: [],
        customerGroupId: customer.groupId ?? null,
        customerGroupName: customer.groupName ?? null,

        // Addresses
        shipping: Object.assign(emptyAddress(), data.shipping || {}),
        billing: Object.assign(emptyAddress(), data.billing || {}),
        differentBilling: !!data.differentBilling,
        phoneCode: data.phoneCode || '63',
        countriesPhoneCodes: data.countriesPhoneCodes || {},
        providers: data.providers || {},
        shippingDropdowns: emptyLists(),
        billingDropdowns: emptyLists(),

        // Shipping and payment methods. Each starts empty, until the saved one is an option.
        paymentMethod: '',
        paymentMethodCustom: '',
        shippingMethod: '',
        shippingMethodCustom: '',
        availableShippingMethods: [],
        availablePaymentMethods: [],
        loadingShipping: false,
        loadingPayments: false,
        initialShippingMethod: data.initialShippingMethod || '',
        initialPaymentMethod: data.initialPaymentMethod || '',
        // The chosen methods when today's lists do not have them, so their selects still name them.
        keptShipping: '',
        keptPayment: null,

        // Product lookup
        productSearch: '',
        productResults: [],
        productDropdownOpen: false,
        productSearched: false,
        lookupMessage: '',

        // Coupon
        couponCode: (data.coupon && data.coupon.code) || '',
        couponDiscount: Number(data.coupon && data.coupon.discount) || 0,
        couponInput: '',
        couponLoading: false,
        couponError: '',

        // Whether the order has someone to sell to, so its name and products can be filled in.
        get hasBuyer() {
            return Boolean(this.customerId) || this.isNewCustomer || this.noCustomer;
        },

        money(value) {
            return symbol + amount.format(parseFloat(value || 0) || 0);
        },

        // What a line's price was last asked for: the group, the product and the quantity. Empty for
        // a line nothing prices: a custom one, or one whose quantity is still being typed.
        priceKey(item) {
            if (item.is_custom || !item.product_id || !(item.quantity >= 1)) return '';
            return JSON.stringify([this.customerGroupId, item.product_id, item.product_variant_id || null, item.quantity]);
        },

        unpricedLines() {
            if (!urls.prices) return [];
            return this.items.filter((item) => this.priceKey(item) !== '' && item.priced_for !== this.priceKey(item));
        },

        // Prices the lines whose quantity or customer group changed. A line still at the price its
        // rules gave takes the new one; a price that was typed, or agreed on a saved order, stays.
        async fetchPrices() {
            const lines = this.unpricedLines();
            const keys = lines.map((item) => this.priceKey(item));
            const turn = ++pricesTurn;
            lines.forEach((item, i) => { item.priced_for = keys[i]; });
            pricesUnderWay = true;
            let prices = null;
            try {
                prices = (await postJson(urls.prices, {
                    customer_group_id: this.customerGroupId,
                    items: lines.map((item) => ({ product_id: item.product_id, product_variant_id: item.product_variant_id || null, quantity: item.quantity })),
                })).prices;
            } catch (e) {
                prices = null;
            }
            if (turn === pricesTurn) pricesUnderWay = false;
            if (!Array.isArray(prices)) {
                this.lookupMessage = PRICES_FAILED;
                return;
            }
            if (this.lookupMessage === PRICES_FAILED) this.lookupMessage = '';
            lines.forEach((item, i) => {
                const priced = prices[i];
                if (!priced || item.priced_for !== keys[i]) return;
                if (sameAmount(item.price, item.group_price)) item.price = priced.price;
                item.group_price = priced.group_price;
                item.group_price_mode = priced.group_price_mode;
                item.base_price = priced.base_price;
            });
        },

        lineTotal(item) {
            return parseFloat(item.price || 0) * (item.quantity || 1);
        },

        overStock(item) {
            return !item.is_custom && item.stock !== undefined && item.quantity > item.stock;
        },

        // The lines' count beside the Lines title.
        get countText() {
            const units = this.items.reduce((n, i) => n + (parseInt(i.quantity, 10) || 0), 0);
            if (this.items.length === 0) return 'Nothing added yet';
            return this.items.length + (this.items.length === 1 ? ' line, ' : ' lines, ') + units + (units === 1 ? ' unit' : ' units');
        },

        get subtotal() {
            return this.items.reduce((sum, i) => sum + this.lineTotal(i), 0);
        },

        get orderTotal() {
            return Math.max(0, this.subtotal + (this.shippingCost || 0) - (this.couponDiscount || 0) + this.kept);
        },

        // The kit's save pattern listens for input and change events; a line added or removed
        // here changes the form without one, so it is raised once the change is on the page.
        touch() {
            this.$nextTick(() => document.getElementById('order-form')?.dispatchEvent(new Event('input', { bubbles: true })));
        },

        async searchCustomers() {
            if (!this.storeId || this.customerSearch.length < 2) {
                this.customerResults = [];
                return;
            }
            this.customerResults = await getJson(`${urls.customers}?store_id=${this.storeId}&q=${encodeURIComponent(this.customerSearch)}`);
            this.customerDropdownOpen = true;
        },

        // The addresses were the customer's, so they go, with what was quoted for them. The products
        // stay, and are priced again once there is another customer.
        clearCustomer() {
            this.customerId = '';
            this.customerFirstName = '';
            this.customerLastName = '';
            this.customerEmail = '';
            this.customerPhone = '';
            this.customerSearch = '';
            this.customerAddresses = [];
            this.customerGroupId = null;
            this.customerGroupName = null;
            this.isNewCustomer = false;
            shippingTurn += 1;
            paymentsTurn += 1;
            this.loadingShipping = false;
            this.loadingPayments = false;
            this.availableShippingMethods = [];
            this.availablePaymentMethods = [];
            this.shippingMethod = '';
            this.paymentMethod = '';
            this.keptShipping = '';
            this.keptPayment = null;
            if (quotedCost !== null && this.shippingCost === quotedCost) this.shippingCost = 0;
            quotedCost = null;
            this.shipping = emptyAddress();
            this.shippingDropdowns = emptyLists();
            this.billing = emptyAddress();
            this.billingDropdowns = emptyLists();
            this.differentBilling = false;
            this.phoneCode = '63';
            this.touch();
        },

        startNewCustomer() {
            this.isNewCustomer = true;
            this.$nextTick(() => this.refreshMethods());
            this.touch();
        },

        selectCustomer(c) {
            this.customerId = c.id;
            this.customerFirstName = c.first_name;
            this.customerLastName = c.last_name;
            this.customerEmail = c.email;
            this.customerPhone = c.phone || '';
            this.customerSearch = c.name;
            this.customerDropdownOpen = false;
            this.customerAddresses = c.addresses || [];
            this.customerGroupId = c.customer_group_id || null;
            this.customerGroupName = c.customer_group_name || null;
            this.isNewCustomer = false;
            // The group decides which shipping and payment methods apply.
            this.$nextTick(() => this.refreshMethods());
            this.touch();
        },

        loadCustomerAddress(addrId) {
            const addr = this.customerAddresses.find((a) => a.id == addrId);
            if (addr) this.applyAddress(addr);
        },

        applyAddress(addr) {
            this.shipping.first_name = addr.first_name || '';
            this.shipping.last_name = addr.last_name || '';
            this.shipping.country_id = String(addr.country_id || '');
            this.shipping.state = addr.state || '';
            this.shipping.city = addr.city || '';
            this.shipping.district = addr.district || '';
            this.shipping.barangay = addr.barangay || '';
            this.shipping.address_1 = addr.address_1 || '';
            this.shipping.postcode = addr.postcode || '';
            this.shipping.phone = addr.phone || '';
            this.phoneCode = this.countriesPhoneCodes[addr.country_id] || '63';
            this.onShippingCountryChange(true);
            this.touch();
        },

        async searchProducts() {
            const term = this.productSearch.trim();
            if (!this.storeId || term.length < 2) {
                this.productResults = [];
                this.productSearched = false;
                this.lookupMessage = '';
                return;
            }
            this.lookupMessage = 'Searching';
            let url = `${urls.products}?store_id=${this.storeId}&q=${encodeURIComponent(this.productSearch)}`;
            if (this.customerGroupId) url += `&customer_group_id=${this.customerGroupId}`;
            const found = await getJson(url);
            if (this.productSearch.trim() !== term) return;
            this.productResults = found;
            this.productSearched = true;
            this.productDropdownOpen = true;
            this.lookupMessage = '';
        },

        addProduct(p) {
            this.items.push({
                product_id: p.product_id,
                product_variant_id: p.product_variant_id,
                name: p.name,
                sku: p.sku || '',
                variant_label: p.variant_label || '',
                price: p.price,
                quantity: 1,
                stock: p.stock ?? 0,
                is_custom: false,
                image: p.image || null,
                group_price: p.group_price ?? null,
                group_price_mode: p.group_price_mode || 'regular',
                base_price: p.base_price || p.price,
            });
            // The lookup priced it for this group, one piece.
            const added = this.items[this.items.length - 1];
            added.priced_for = this.priceKey(added);
            this.productSearch = '';
            this.productResults = [];
            this.productSearched = false;
            this.productDropdownOpen = false;
            this.lookupMessage = (p.name + (p.variant_label ? ' (' + p.variant_label + ')' : '')) + ' is added.';
            this.refreshMethods();
            this.touch();
        },

        addCustomItem() {
            this.items.push({
                product_id: '',
                product_variant_id: '',
                name: '',
                sku: '',
                variant_label: '',
                price: 0,
                quantity: 1,
                is_custom: true,
                image: null,
                group_price: null,
                group_price_mode: 'regular',
                base_price: 0,
            });
            this.$nextTick(() => this.refreshMethods());
            this.touch();
        },

        removeLine(index) {
            this.items.splice(index, 1);
            this.$nextTick(() => this.refreshMethods());
            this.touch();
        },

        // A select bound with x-model does not pick up a value whose option was added later, so
        // the value is cleared and set again once the options are on the page.
        async syncSelect(obj, prop) {
            const saved = obj[prop];
            if (!saved) return;
            obj[prop] = '';
            await this.$nextTick();
            obj[prop] = saved;
        },

        // The address lists, the same for the shipping and the billing address. With preserve the
        // address is a saved one: each saved place stays chosen, in its list or not.
        async _onCountryChange(addr, lists, preserve) {
            this.phoneCode = this.countriesPhoneCodes[addr.country_id] || '63';
            if (!preserve) { addr.state = ''; addr.city = ''; addr.district = ''; addr.barangay = ''; }
            Object.assign(lists, emptyLists());
            if (!addr.country_id) return;

            const provider = this.providers[addr.country_id];
            if (provider) {
                lists.hasProvider = true;
                const rootField = provider.fields.find((f) => !f.paramFrom);
                if (rootField) {
                    const provinces = await getPlaces(rootField.endpoint);
                    lists.provinces = preserve ? withSaved(provinces, addr.state) : provinces;
                    if (preserve) {
                        await this.$nextTick();
                        await this.syncSelect(addr, 'state');
                        await this._onProvinceChange(addr, lists, true);
                    }
                }
            } else {
                // A country without zones takes its state as text, so only a real list is added to.
                const zones = await getPlaces(`${urls.zones}?country_id=${addr.country_id}`);
                lists.zones = preserve && zones.length > 0 ? withSaved(zones, addr.state) : zones;
                if (preserve && addr.state) { await this.$nextTick(); await this.syncSelect(addr, 'state'); }
            }
        },

        // The places of one level under the parent chosen above it. A parent that is not chosen,
        // or is a saved one its list does not have, has none.
        async _placesUnder(addr, key, parents, parentName) {
            const parent = (parents || []).find((place) => place.name === parentName);
            const field = this.providers[addr.country_id]?.fields.find((f) => f.key === key);
            if (!parent?.id || !field) return [];
            return getPlaces(`${field.endpoint}?${field.paramName}=${parent.id}`);
        },

        async _onProvinceChange(addr, lists, preserve) {
            if (!preserve) { addr.city = ''; addr.district = ''; addr.barangay = ''; }
            Object.assign(lists, { cities: [], districts: [], barangays: [] });
            const cities = await this._placesUnder(addr, 'city', lists.provinces, addr.state);
            lists.cities = preserve ? withSaved(cities, addr.city) : cities;
            if (preserve) { await this.$nextTick(); await this.syncSelect(addr, 'city'); await this._onCityChange(addr, lists, true); }
        },

        async _onCityChange(addr, lists, preserve) {
            if (!preserve) { addr.district = ''; addr.barangay = ''; }
            Object.assign(lists, { districts: [], barangays: [] });
            const districts = await this._placesUnder(addr, 'district', lists.cities, addr.city);
            lists.districts = preserve ? withSaved(districts, addr.district) : districts;
            if (lists.districts.length > 0) {
                if (preserve) { await this.$nextTick(); await this.syncSelect(addr, 'district'); await this._onDistrictChange(addr, lists, true); }
                return;
            }
            await this._loadBarangays(addr, lists, lists.cities, addr.city, preserve);
        },

        async _onDistrictChange(addr, lists, preserve) {
            if (!preserve) { addr.barangay = ''; }
            lists.barangays = [];
            await this._loadBarangays(addr, lists, lists.districts, addr.district, preserve);
        },

        async _loadBarangays(addr, lists, parents, parentName, preserve) {
            const barangays = await this._placesUnder(addr, 'barangay', parents, parentName);
            lists.barangays = preserve ? withSaved(barangays, addr.barangay) : barangays;
            if (preserve) { await this.$nextTick(); await this.syncSelect(addr, 'barangay'); }
        },

        onShippingCountryChange(preserve) { this._onCountryChange(this.shipping, this.shippingDropdowns, preserve); this.$nextTick(() => this.refreshMethods()); },
        onShippingProvinceChange(preserve) { this._onProvinceChange(this.shipping, this.shippingDropdowns, preserve); this.$nextTick(() => this.refreshMethods()); },
        onShippingCityChange(preserve) { this._onCityChange(this.shipping, this.shippingDropdowns, preserve); this.$nextTick(() => this.refreshMethods()); },
        onShippingDistrictChange(preserve) { return this._onDistrictChange(this.shipping, this.shippingDropdowns, preserve); },

        onBillingCountryChange(preserve) { return this._onCountryChange(this.billing, this.billingDropdowns, preserve); },
        onBillingProvinceChange(preserve) { return this._onProvinceChange(this.billing, this.billingDropdowns, preserve); },
        onBillingCityChange(preserve) { return this._onCityChange(this.billing, this.billingDropdowns, preserve); },
        onBillingDistrictChange(preserve) { return this._onDistrictChange(this.billing, this.billingDropdowns, preserve); },

        onShippingMethodChange() {
            const selected = this.availableShippingMethods.find((sm) => sm.name === this.shippingMethod);
            if (selected) this.shippingCost = parseFloat(selected.cost) || 0;
            quotedCost = selected ? this.shippingCost : null;
            this.fetchPaymentMethods();
        },

        // What the shipping methods are quoted from.
        shippingQuestion() {
            return {
                country_id: this.shipping.country_id,
                state: this.shipping.state,
                city: this.shipping.city,
                barangay: this.shipping.barangay,
                postcode: this.shipping.postcode,
                items: this.items.map((i) => ({ product_id: i.product_id, product_variant_id: i.product_variant_id, quantity: i.quantity, price: i.price })),
                customer_group_id: this.customerGroupId,
            };
        },

        // After a change: the prices first, then what is worked out from them.
        refreshMethods() {
            if (this.unpricedLines().length === 0) {
                if (!pricesUnderWay) this.refreshAmounts();
                return;
            }
            const run = this.fetchPrices().then(() => { if (pricesRun === run) this.refreshAmounts(); });
            pricesRun = run;
        },

        refreshAmounts() {
            if (this.items.length > 0 && this.shipping.country_id) {
                shippingRun = this.fetchShippingMethods().then(() => this.fetchPaymentMethods());
            }
            this.refreshCoupon();
        },

        async fetchShippingMethods() {
            if (!this.shipping.country_id || this.items.length === 0) {
                this.availableShippingMethods = [];
                return;
            }
            const question = this.shippingQuestion();
            const turn = ++shippingTurn;
            shippingFor = JSON.stringify(question);
            this.loadingShipping = true;
            let methods = [];
            try {
                methods = (await postJson(urls.shipping, question)).methods || [];
            } catch (e) {
                methods = [];
            }
            if (turn !== shippingTurn) return;
            const chosen = this.shippingMethod;
            const match = methods.find((sm) => sm.name === chosen);
            this.availableShippingMethods = methods;
            this.keptShipping = chosen && chosen !== 'custom' && !match ? chosen : '';
            if (this.initialShippingMethod) {
                this.initialShippingMethod = '';
                // A saved cost is the quote's own only when the two agree.
                if (match && parseFloat(match.cost) === this.shippingCost) quotedCost = this.shippingCost;
            } else {
                this.followQuote();
            }
            this.loadingShipping = false;
            await this.$nextTick();
            await this.syncSelect(this, 'shippingMethod');
        },

        // The cost still is what the method was quoted at, so it takes the new quote. A typed one is left.
        followQuote() {
            const selected = this.availableShippingMethods.find((sm) => sm.name === this.shippingMethod);
            if (!selected || quotedCost === null || this.shippingCost !== quotedCost) return;
            this.shippingCost = parseFloat(selected.cost) || 0;
            quotedCost = this.shippingCost;
        },

        async fetchPaymentMethods() {
            if (this.items.length === 0) {
                this.availablePaymentMethods = [];
                return;
            }
            const turn = ++paymentsTurn;
            this.loadingPayments = true;
            let methods = [];
            try {
                const weight = this.items.reduce((sum, i) => sum + (parseFloat(i.weight) || 0) * (i.quantity || 1), 0);
                const quantity = this.items.reduce((sum, i) => sum + (i.quantity || 1), 0);
                const answer = await postJson(urls.payments, {
                    country_id: this.shipping.country_id,
                    state: this.shipping.state,
                    city: this.shipping.city,
                    barangay: this.shipping.barangay,
                    postcode: this.shipping.postcode,
                    subtotal: this.subtotal,
                    weight,
                    quantity,
                    customer_group_id: this.customerGroupId,
                    shipping_method_key: this.shippingMethod !== 'custom' ? this.shippingMethod : null,
                });
                methods = answer.methods || [];
            } catch (e) {
                methods = [];
            }
            if (turn !== paymentsTurn) return;
            const chosen = this.paymentMethod;
            const named = this.availablePaymentMethods.find((pm) => pm.key === chosen) || this.keptPayment || { key: chosen, name: chosen };
            this.availablePaymentMethods = methods;
            this.keptPayment = chosen && chosen !== 'custom' && !methods.some((pm) => pm.key === chosen) ? { key: named.key, name: named.name } : null;
            this.loadingPayments = false;
            await this.$nextTick();
            await this.syncSelect(this, 'paymentMethod');
        },

        // What a coupon is judged on: the lines, their sub-total and the customer.
        couponQuestion() {
            return {
                subtotal: this.subtotal,
                customer_id: this.customerId || null,
                order_id: data.orderId || null,
                items: this.items.map((i) => ({ product_id: i.product_id || null, price: parseFloat(i.price) || 0, quantity: parseInt(i.quantity, 10) || 1 })),
            };
        },

        couponIsStale() {
            return Boolean(this.couponCode && urls.coupon) && JSON.stringify(this.couponQuestion()) !== couponFor;
        },

        // Asks about a code. Nothing comes back when a later check, or Remove, has overtaken it.
        async checkCoupon(code) {
            const question = this.couponQuestion();
            const turn = ++couponTurn;
            couponFor = JSON.stringify(question);
            this.couponLoading = true;
            let answer;
            try {
                answer = await postJson(urls.coupon, { code, ...question });
            } catch (e) {
                answer = { success: false, message: 'The coupon could not be checked. Try again.' };
            }
            if (turn !== couponTurn) return null;
            this.couponLoading = false;
            return answer;
        },

        async applyCoupon() {
            const code = this.couponInput.trim();
            if (!code || !urls.coupon) return;
            this.couponError = '';
            const answer = await this.checkCoupon(code);
            if (!answer) return;
            if (answer.success) {
                this.couponCode = answer.coupon_code;
                this.couponDiscount = answer.discount;
                this.couponInput = '';
                this.touch();
            } else {
                this.couponError = answer.message || 'This coupon cannot be used.';
            }
        },

        // The order changed, so its coupon is worked out again. One that no longer applies keeps
        // the discount it gave and says so; keeping or removing it is the admin's choice.
        refreshCoupon() {
            if (this.couponIsStale()) couponRun = this.recheckCoupon();
            return couponRun;
        },

        async recheckCoupon() {
            const answer = await this.checkCoupon(this.couponCode);
            if (!answer) return;
            if (answer.success) {
                this.couponDiscount = answer.discount;
                this.couponError = '';
                this.touch();
            } else {
                this.couponError = `${answer.message || 'This coupon cannot be used.'} The discount was not updated.`;
            }
        },

        removeCoupon() {
            couponTurn += 1;
            this.couponLoading = false;
            this.couponCode = '';
            this.couponDiscount = 0;
            this.couponInput = '';
            this.couponError = '';
            this.touch();
        },

        // Save, pressed before the page has opened fully or before a change has its new amounts,
        // waits for them and then goes on. It stops when the prices could not be read or the coupon
        // is refused on the way, so the message is seen; the next press saves.
        async holdSave(event) {
            if (event.target.id !== 'order-form') return;
            const shippingIsStale = () => shippingFor !== null && this.items.length > 0 && Boolean(this.shipping.country_id)
                && JSON.stringify(this.shippingQuestion()) !== shippingFor;
            if (!holding && opened && !pricesUnderWay && this.unpricedLines().length === 0 && !this.couponLoading && !this.loadingShipping && !this.couponIsStale() && !shippingIsStale()) return;

            event.preventDefault();
            event.stopImmediatePropagation();
            if (holding) return;
            holding = true;
            const form = event.target;
            const button = event.submitter;
            const refusedBefore = this.couponError;
            const failedBefore = this.lookupMessage === PRICES_FAILED;
            try {
                await opening;
                if (this.unpricedLines().length > 0) this.refreshMethods();
                await pricesRun;
                if (shippingIsStale()) shippingRun = this.fetchShippingMethods();
                this.refreshCoupon();
                await Promise.all([shippingRun, couponRun]);
                await this.$nextTick();
            } finally {
                holding = false;
            }
            if (this.lookupMessage === PRICES_FAILED && !failedBefore) return;
            if (this.couponCode && this.couponError && this.couponError !== refusedBefore) return;
            form.requestSubmit(button || undefined);
        },

        // The saved address lists, then the methods that depend on them.
        init() {
            // The page priced its lines, except the ones a refused save sent back.
            this.items.forEach((item) => { if (item.group_price != null) item.priced_for = this.priceKey(item); });
            couponFor = JSON.stringify(this.couponQuestion());
            opening = this.open().finally(() => { opened = true; });
            return opening;
        },

        // The saved methods, chosen before the lists load, so a save never goes without them.
        async showSavedMethods() {
            this.keptShipping = this.initialShippingMethod;
            this.keptPayment = this.initialPaymentMethod ? { key: this.initialPaymentMethod, name: data.paymentTitle || this.initialPaymentMethod } : null;
            await this.$nextTick();
            this.shippingMethod = this.keptShipping;
            this.paymentMethod = this.initialPaymentMethod;
        },

        async open() {
            await this.showSavedMethods();
            if (this.unpricedLines().length > 0) await this.fetchPrices();
            if (this.shipping.country_id) await this._onCountryChange(this.shipping, this.shippingDropdowns, true);
            if (this.billing.country_id) await this._onCountryChange(this.billing, this.billingDropdowns, true);
            if (this.items.length > 0 && this.shipping.country_id) {
                await this.fetchShippingMethods();
                await this.fetchPaymentMethods();
            }
        },
    };
}

window.orderForm = orderForm;
