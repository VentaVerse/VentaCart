// The product page (create and edit). Its fields are Alpine components, which this script
// defines before Alpine starts: productForm (the Variations, the specials and discounts and what
// buyers pay now), brandSearch, chipPicker (categories and tags) and imageManager. The page's
// starting values come from the product-form-data block. The description editor is TinyMCE.
//
// The kit's save pattern watches the form's input and change events. A control Alpine changes
// without such an event (a chip added, a row removed) calls touch(), which raises one after the
// change has reached the page.

function pageData() {
    const block = document.getElementById('product-form-data');
    if (!block) return null;
    try {
        return JSON.parse(block.textContent || '{}');
    } catch (e) {
        return null;
    }
}

const data = pageData();

function productFormElement() {
    return document.getElementById('product-form');
}

function raiseInput() {
    productFormElement()?.dispatchEvent(new Event('input', { bubbles: true }));
}

/*
 * What one special price or discount charges, by the same rule as
 * App\Services\PriceResolver::apply(), so the "What buyers pay now" summary matches the
 * storefront and the cart. A fixed price keeps the Variation's difference from the product's own
 * price; a percentage comes off the Variation's own price. Never below zero.
 */
function priceAfterRule(priceType, value, regularPrice, productPrice) {
    const price = priceType === 'percent'
        ? regularPrice * (1 - value / 100)
        : value + (regularPrice - productPrice);
    return Math.max(0, Math.round(price * 100) / 100);
}

/*
 * The store's wall-clock time now, as "YYYY-MM-DD HH:MM:SS". Special dates are store time, so the
 * status a row shows must not depend on the zone of the browser that is looking at it.
 */
function storeClock(zone) {
    const now = new Date();
    try {
        const parts = {};
        new Intl.DateTimeFormat('en-CA', {
            timeZone: zone, hourCycle: 'h23',
            year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit',
        }).formatToParts(now).forEach((p) => { parts[p.type] = p.value; });
        return `${parts.year}-${parts.month}-${parts.day} ${parts.hour}:${parts.minute}:${parts.second}`;
    } catch (e) {
        const pad = (n) => String(n).padStart(2, '0');
        return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())} ${pad(now.getHours())}:${pad(now.getMinutes())}:${pad(now.getSeconds())}`;
    }
}

function cartesian(arrays) {
    if (arrays.length === 0) return [];
    return arrays.reduce((acc, curr) => {
        const result = [];
        acc.forEach((a) => curr.forEach((b) => result.push([...a, b])));
        return result;
    }, [[]]);
}

function productForm() {
    const d = data || {};
    const storeZone = d.storeZone || 'UTC';

    return {
        variationTypes: d.types || [],
        variations: d.variations || [],
        specials: d.specials || [],
        discounts: d.discounts || [],
        priceGroups: d.priceGroups || [],
        rowErrors: d.rowErrors || {},
        storeSymbol: d.storeSymbol || '',
        basePrice: parseFloat(d.basePrice) || 0,
        // Refreshed every half minute, so a special that starts or ends while the form is open
        // changes its status and the summary without a reload.
        storeNow: storeClock(storeZone),

        // Two types with a dozen values each is 144 rows of six controls: a table nobody fills
        // by hand.
        maxCombinations: 60,
        comboRefused: 0,

        // Which row the library is filling. The photo field owns the library; this owns the aim.
        pickingFor: null,

        init() {
            setInterval(() => { this.storeNow = storeClock(storeZone); }, 30000);
            if (this.variationTypes.length > 0) {
                this.generateCombinations();
            }
            // Rows that lack a sign or an amount get the defaults.
            this.variations.forEach((v) => {
                if (v.modifier_sign === undefined) v.modifier_sign = '+';
                if (v.modifier_amount === undefined) v.modifier_amount = '0.00';
            });
        },

        touch() {
            this.$nextTick(raiseInput);
        },

        openTab(key) {
            document.getElementById('product-tab-' + key)?.click();
        },

        get hasVariations() {
            return this.variations.length > 0;
        },

        get totalVariationQty() {
            return this.variations.reduce((sum, v) => sum + (parseInt(v.quantity, 10) || 0), 0);
        },

        /* ---- Variations ---- */

        addVariationType() {
            if (this.variationTypes.length >= 2) return;
            this.variationTypes.push({ name: '', values: [''] });
        },

        removeVariationType(index) {
            this.variationTypes.splice(index, 1);
            this.generateCombinations();
        },

        generateCombinations() {
            const types = this.variationTypes.filter((t) => t.name && t.values.some((v) => v));

            if (types.length === 0) {
                this.variations = [];
                return;
            }

            const valueSets = types.map((t, ti) => t.values
                .map((v, vi) => ({ value: v, key: ti + '_' + vi }))
                .filter((v) => v.value));

            const combinations = cartesian(valueSets);

            // Refused before it is built, because building it and then explaining it is worse.
            if (combinations.length > this.maxCombinations) {
                this.comboRefused = combinations.length;
                return;
            }
            this.comboRefused = 0;

            // Keyed by the combination's identity (the type and value positions), never by the
            // words on screen: the value inputs fire on every keystroke, so a lookup by label
            // missed for one frame while a typo was corrected and rebuilt the row empty.
            const identity = (v) => (v.value_keys || []).join('|');
            const previous = {};
            this.variations.forEach((v) => { previous[identity(v)] = v; });

            this.variations = combinations.map((combo) => {
                const keys = combo.map((c) => c.key);
                const existing = previous[keys.join('|')];
                return {
                    label: combo.map((c) => c.value).join(' / '),
                    value_keys: keys,
                    sku: existing?.sku || '',
                    price: existing?.price || 0,
                    modifier_sign: existing?.modifier_sign || '+',
                    modifier_amount: existing?.modifier_amount ?? '0.00',
                    quantity: existing?.quantity || 0,
                    weight: existing?.weight || '',
                    is_active: existing?.is_active ?? true,
                    image: existing?.image || '',
                };
            });
        },

        /**
         * Drop one combination without touching the values above. It comes back the next time
         * the values change, because the table is generated from them.
         */
        dropCombination(index) {
            this.variations.splice(index, 1);
            this.touch();
        },

        pickFor(variation, event) {
            // By selector: the field carries its own x-data, so a ref does not reach it.
            const field = this.$root.querySelector('[data-media-picker="__variant_image"]');
            if (!field) return;

            this.pickingFor = variation;
            // The library opens beside the photo this row holds.
            window.Alpine.$data(field).value = variation.image || '';
            field.dispatchEvent(new CustomEvent('media:open', { detail: { from: event.currentTarget } }));
        },

        assignVariationImage(path) {
            if (!this.pickingFor || !path) return;
            this.pickingFor.image = path;
            this.pickingFor = null;
            this.touch();
        },

        isSkuDuplicate(sku, currentIndex) {
            if (!sku) return false;
            const parentSku = document.getElementById('f-sku')?.value || '';
            if (parentSku && sku === parentSku) return true;
            return this.variations.some((v, i) => i !== currentIndex && v.sku && v.sku === sku);
        },

        // A Variation's price is the product's price plus its signed modifier. basePrice follows
        // the Price box as it is typed, so the totals beside each row follow it too.
        variationTotalPrice(variation) {
            const sign = variation.modifier_sign === '-' ? -1 : 1;
            const amount = parseFloat(variation.modifier_amount) || 0;
            return Math.max(0, (this.basePrice || 0) + (sign * amount));
        },

        /* ---- Specials & Discounts ---- */

        addSpecial() {
            this.specials.push({ price_type: 'percent', value: '', date_start: '', time_start: '', date_end: '', time_end: '' });
        },

        addDiscount() {
            this.discounts.push({ customer_group_id: '', quantity: 1, price_type: 'percent', value: '' });
        },

        money(amount) {
            return this.storeSymbol + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        // The amount as a number when the server would accept it, otherwise null; an unfinished
        // row is left out of the summary.
        ruleValue(row) {
            if (row.value === '' || row.value === null || row.value === undefined) return null;
            const value = parseFloat(row.value);
            if (isNaN(value)) return null;
            if (row.price_type === 'percent') return value > 0 && value < 100 ? value : null;
            return value >= 0 ? value : null;
        },

        // A rule that does not lower the price is saved but never applies, which is worth saying
        // while the merchant types.
        notBelowRegular(row) {
            const value = this.ruleValue(row);
            if (value === null) return false;
            const regular = this.basePrice || 0;
            return priceAfterRule(row.price_type, value, regular, regular) >= regular;
        },

        // Store-time moments compare as strings in this fixed format. An empty time is the start
        // or the end of the day, as on save.
        moment(date, time, endOfDay) {
            if (!date) return null;
            if (!time) return date + (endOfDay ? ' 23:59:59' : ' 00:00:00');
            return date + ' ' + (time.length === 5 ? time + ':00' : time);
        },

        // Scheduled, On now or Ended; empty while the dates are incomplete or the end comes
        // before the start.
        specialStatus(special) {
            const end = this.moment(special.date_end, special.time_end, true);
            if (!end) return '';
            const start = this.moment(special.date_start, special.time_start, false);
            if (start && end < start) return '';
            if (end < this.storeNow) return 'Ended';
            if (start && start > this.storeNow) return 'Scheduled';
            return 'On now';
        },

        ruleName(rule) {
            return rule === 'special' ? 'Special' : (rule === 'discount' ? 'Discount' : '');
        },

        isForSale(variation) {
            return variation.is_active !== false && variation.is_active !== 0 && variation.is_active !== '0';
        },

        // One column per Variation for sale, or the product's own price.
        get payColumns() {
            const live = this.variations.filter((v) => this.isForSale(v));
            if (live.length === 0) {
                return [{ name: 'Base price', regular: Math.round((this.basePrice || 0) * 100) / 100 }];
            }
            return live.map((v) => ({ name: v.label, regular: Math.round(this.variationTotalPrice(v) * 100) / 100 }));
        },

        // One row per customer group buying one item: the lowest of the regular price, every
        // special that is on now, and the lowest discount for the group or for all groups. A
        // special wins a tie, as in PriceResolver::resolve().
        get payRows() {
            const product = this.basePrice || 0;
            const columns = this.payColumns;
            const specials = this.specials.filter((s) => this.ruleValue(s) !== null && this.specialStatus(s) === 'On now');
            const discounts = this.discounts.filter((x) => this.ruleValue(x) !== null && parseInt(x.quantity, 10) === 1);

            const lowest = (rows, regular) => rows.reduce((best, row) => {
                const price = priceAfterRule(row.price_type, this.ruleValue(row), regular, product);
                return best === null || price < best ? price : best;
            }, null);

            return this.priceGroups.map((group) => {
                const mine = discounts.filter((x) => String(x.customer_group_id ?? '') === '' || String(x.customer_group_id) === group.id);
                const cells = columns.map((col) => {
                    const special = lowest(specials, col.regular);
                    const discount = lowest(mine, col.regular);
                    if (special !== null && special < col.regular && (discount === null || special <= discount)) {
                        return { price: special, regular: col.regular, rule: 'special' };
                    }
                    if (discount !== null && discount < col.regular) {
                        return { price: discount, regular: col.regular, rule: 'discount' };
                    }
                    return { price: col.regular, regular: col.regular, rule: '' };
                });
                // The rule is named once under the group when one rule lowered every price in
                // the row, otherwise under each price.
                const rules = [...new Set(cells.map((c) => c.rule))];
                const rule = rules.length === 1 ? rules[0] : '';
                return { id: group.id, name: group.name, cells, rule };
            });
        },
    };
}

/* ---- the brand box: search the store's brands, post the pick as brand_id ---- */
function brandSearch() {
    const brand = (data && data.brand) || { id: '', name: '', searchUrl: '' };

    return {
        search: brand.name || '',
        selectedId: brand.id || '',
        selectedName: brand.name || '',
        results: [],
        open: false,
        loading: false,

        async fetchResults() {
            if (this.search.length < 1) {
                this.results = [];
                return;
            }
            this.loading = true;
            try {
                const url = brand.searchUrl + '?store_id=1&q=' + encodeURIComponent(this.search);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                this.results = await response.json();
            } catch (e) {
                this.results = [];
            }
            this.loading = false;
            this.open = true;
        },

        select(item) {
            this.selectedId = item.id;
            this.selectedName = item.name;
            this.search = item.name;
            this.open = false;
        },

        clear() {
            this.selectedId = '';
            this.selectedName = '';
            this.search = '';
            this.results = [];
        },
    };
}

/* ---- chips with a search to add one: the categories and the tags ---- */
function chipPicker(listKey, selectedKey) {
    const all = (data && data[listKey]) || [];
    const chosenIds = (data && data[selectedKey]) || [];

    return {
        all,
        selected: [...chosenIds],
        search: '',
        open: false,

        get filtered() {
            const q = this.search.toLowerCase();
            return this.all.filter((item) => !this.selected.includes(item.id) && (!q || item.name.toLowerCase().includes(q)));
        },

        get chosen() {
            return this.all.filter((item) => this.selected.includes(item.id));
        },

        add(item) {
            this.selected.push(item.id);
            this.search = '';
            this.open = false;
        },

        remove(id) {
            this.selected = this.selected.filter((i) => i !== id);
        },
    };
}

/* ---- the product's images, in order; the first is the main image ---- */
function imageManager() {
    return {
        items: ((data && data.images) || []).slice(),
        dragFrom: null,

        init() {
            this.$watch('items', () => this.syncCount());
        },

        // The count on the Images tab, which sits outside this component.
        syncCount() {
            const count = document.querySelector('[data-tab-count="images"]');
            if (!count) return;
            count.textContent = String(this.items.length);
            count.hidden = this.items.length === 0;
        },

        changed() {
            this.$nextTick(raiseInput);
        },

        say(text) {
            document.dispatchEvent(new CustomEvent('ui:toast', { detail: { state: 'good', text } }));
        },

        dragStart(index, event) {
            this.dragFrom = index;
            event.dataTransfer.effectAllowed = 'move';
            try { event.dataTransfer.setData('text/plain', String(index)); } catch (e) { /* some browsers refuse */ }
        },

        dragOver(event) {
            if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
        },

        drop(index) {
            if (this.dragFrom === null) return;
            const from = this.dragFrom;
            this.dragFrom = null;
            if (from === index) return;
            const [moved] = this.items.splice(from, 1);
            this.items.splice(index, 0, moved);
            this.changed();
        },

        /** Move one image, keeping focus on it. */
        moveItem(from, to) {
            if (to < 0 || to >= this.items.length || from === to) return;
            const [moved] = this.items.splice(from, 1);
            this.items.splice(to, 0, moved);
            this.changed();
            this.$nextTick(() => {
                this.$refs.grid?.querySelectorAll('.photo')[to]?.focus();
            });
            this.say(to === 0 ? 'Moved to first. This is now the main image.' : 'Moved to position ' + (to + 1) + '.');
        },

        removeItem(index) {
            this.items.splice(index, 1);
            this.changed();
        },

        /**
         * Opens the media library to add images. What the product already carries shows as
         * added, so the same photo is never offered twice.
         */
        openPicker(event) {
            const field = this.$root.querySelector('[data-media-picker="__product_images"]');
            if (!field) return;
            window.Alpine.$data(field).value = this.items.map((i) => i.path);
            field.dispatchEvent(new CustomEvent('media:open', { detail: { from: event.currentTarget } }));
        },

        /** What came back. The order is the merchant's, so new ones go last. */
        addPaths(paths, files = []) {
            const urls = new Map((files || []).map((f) => [f.path, f.url]));
            (paths || []).forEach((path) => {
                if (this.items.some((i) => i.path === path)) return;
                this.items.push({ path, url: urls.get(path) || window.storageUrl(path) });
            });
            this.changed();
        },
    };
}

/* ---- the description editor ---- */
function startDescriptionEditor() {
    const field = document.querySelector('textarea[data-product-description]');
    if (!field || typeof window.tinymce === 'undefined') return;

    window.tinymce.init({
        target: field,
        height: 350,
        menubar: false,
        plugins: 'lists link autolink code table media',
        toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist | link table media | removeformat code',
        media_live_embeds: true,
        media_alt_source: false,
        media_poster: false,
        content_style: 'body { font-family: Archivo, ui-sans-serif, system-ui, sans-serif; font-size: 14px; }',
        branding: false,
        promotion: false,
        license_key: 'gpl',
        relative_urls: false,
        remove_script_host: true,
        setup(editor) {
            // The editor lives outside the form's input events; it writes back to the textarea
            // and raises input on every edit, so the save bar and the leave guard see it.
            editor.on('input change undo redo', () => {
                editor.save();
                raiseInput();
            });
        },
    });
}

window.productForm = productForm;
window.brandSearch = brandSearch;
window.chipPicker = chipPicker;
window.imageManager = imageManager;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startDescriptionEditor);
} else {
    startDescriptionEditor();
}
