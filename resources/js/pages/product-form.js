// The product page (create and edit). Its fields are Alpine components, which this script
// defines before Alpine starts: productForm (the Variations), brandSearch, chipPicker (categories
// and tags), relatedPicker (related products), attributePicker (the Attributes card) and imageManager. The page's starting values
// come from the product-form-data block. The description editor is TinyMCE. The Specials &
// Discounts tab is drawn by the server and its rows are worked by the shared price-rows script.
// The product's own cost boxes give way to the Variations' costs as rows come and go, through the
// shared cost-fields script.

import { initPriceRows } from '../admin/price-rows.js';
import { showOwnCost, ownCost } from '../admin/cost-fields.js';
import { dropValue } from '../admin/variation-keys.js';
import { openMedia } from '../ui/media-fields.js';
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

    return {
        variationTypes: d.types || [],
        variations: d.variations || [],
        rowErrors: d.rowErrors || {},
        basePrice: parseFloat(d.basePrice) || 0,

        // Two types with a dozen values each is 144 rows of six controls: a table nobody fills
        // by hand.
        maxCombinations: 60,
        comboRefused: 0,

        // Which row the library is filling. The photo field owns the library; this owns the aim.
        pickingFor: null,

        init() {
            // The rows are drawn as given: a combination that was removed stays removed. They are only
            // made here when the types came without any.
            if (this.variationTypes.length > 0 && this.variations.length === 0 && !d.refused) {
                this.generateCombinations();
            }
            // Rows that lack a sign or an amount get the defaults.
            this.variations.forEach((v) => {
                if (v.modifier_sign === undefined) v.modifier_sign = '+';
                if (v.modifier_amount === undefined) v.modifier_amount = '0.00';
                if (v.cost_amount === undefined || v.cost_amount === null) v.cost_amount = '';
                if (v.cost_additional === undefined || v.cost_additional === null) v.cost_additional = '';
            });
            // With rows the product's own cost gives way to each row's.
            this.$watch('variations.length', (n) => showOwnCost(productFormElement(), n > 0));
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

        removeValue(type, typeIndex, valueIndex) {
            type.values.splice(valueIndex, 1);
            this.variations = dropValue(this.variations, typeIndex, valueIndex);
            this.generateCombinations();
            this.touch();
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
                    // The stored Variation the row was drawn from, so the save keeps its id.
                    id: existing?.id ?? null,
                    label: combo.map((c) => c.value).join(' / '),
                    value_keys: keys,
                    sku: existing?.sku || '',
                    price: existing?.price || 0,
                    modifier_sign: existing?.modifier_sign || '+',
                    modifier_amount: existing?.modifier_amount ?? '0.00',
                    quantity: existing?.quantity || 0,
                    weight: existing?.weight || '',
                    // A new row starts from the product's own cost, as its boxes hold it.
                    cost_amount: existing ? (existing.cost_amount ?? '') : ownCost(productFormElement(), 'cost_amount'),
                    cost_additional: existing ? (existing.cost_additional ?? '') : ownCost(productFormElement(), 'cost_additional'),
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

/* ---- related products: chips in the order they were added, found by searching the catalog ---- */
function relatedPicker() {
    const related = (data && data.related) || { chosen: [], searchUrl: '' };
    let asked = 0;

    return {
        chosen: [...related.chosen],
        results: [],
        search: '',
        status: '',
        open: false,

        async find() {
            const term = this.search.trim();
            const ticket = ++asked;
            this.open = true;
            if (term === '') {
                this.results = [];
                this.status = '';
                return;
            }
            try {
                const url = new URL(related.searchUrl, window.location.origin);
                url.searchParams.set('q', term);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error(String(response.status));
                const found = await response.json();
                if (ticket !== asked) return;
                this.results = found.filter((item) => !this.chosen.some((c) => c.id === item.id));
                this.status = this.results.length ? '' : 'No product matches.';
            } catch (e) {
                if (ticket !== asked) return;
                this.results = [];
                this.status = 'The search did not answer. Try again.';
            }
        },

        first() {
            if (this.open && this.results.length) this.add(this.results[0]);
        },

        add(item) {
            if (!this.chosen.some((c) => c.id === item.id)) this.chosen.push(item);
            asked++;
            this.search = '';
            this.results = [];
            this.status = '';
            this.open = false;
        },

        remove(id) {
            this.chosen = this.chosen.filter((item) => item.id !== id);
        },
    };
}

/* ---- the Attributes card: the ones the product has, and a search to add another ---- */
// Every attribute's field is on the page, so the form posts what it always has: a hidden one
// posts empty, which leaves it off the product. Adding one shows its field; removing one
// empties it and hides it again.
function attributePicker() {
    const all = (data && data.attributes) || [];

    return {
        all,
        shown: [...((data && data.shownAttributeIds) || [])],
        search: '',
        open: false,

        get available() {
            return this.all.filter((item) => !this.shown.includes(item.id));
        },

        get filtered() {
            const q = this.search.trim().toLowerCase();
            return this.available.filter((item) => !q || item.name.toLowerCase().includes(q) || item.group.toLowerCase().includes(q));
        },

        isShown(id) {
            return this.shown.includes(id);
        },

        anyShown(ids) {
            return ids.some((id) => this.shown.includes(id));
        },

        add(item) {
            if (!this.shown.includes(item.id)) this.shown.push(item.id);
            this.search = '';
            this.open = false;
            this.$nextTick(() => document.getElementById('f-attr-' + item.id)?.focus());
        },

        remove(id) {
            const field = document.getElementById('f-attr-' + id);
            if (field) field.value = '';
            this.shown = this.shown.filter((i) => i !== id);
            // Its button is gone, so focus moves to the search, without opening the list.
            this.$nextTick(() => {
                document.getElementById('f-attribute-search')?.focus();
                this.open = false;
            });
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
         * Opens the media library to add images, in the main image's folder. What the product
         * already carries shows as added, so the same photo is never offered twice.
         */
        openPicker(event) {
            const held = this.items.map((i) => i.path);
            const main = held.length ? String(held[0]) : '';
            openMedia({
                mode: 'multi',
                kind: 'products',
                value: [],
                inUse: held,
                start: main.includes('/') ? main.slice(0, main.lastIndexOf('/')) : undefined,
                opener: event.currentTarget,
                onChoose: (files) => this.addPaths((files || []).map((f) => f.path), files),
            });
        },

        /** What came back. The order is the merchant's, so new ones go last. */
        addPaths(paths, files = []) {
            // The library's own small copy, never the original.
            const urls = new Map((files || []).map((f) => [f.path, f.thumb || f.url]));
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
            // and raises input on every edit, so the dirty check and the leave guard see it.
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
window.relatedPicker = relatedPicker;
window.attributePicker = attributePicker;
window.imageManager = imageManager;

// The Specials & Discounts lists; the summary's Edit Variations opens the Variations tab.
function startPriceRows() {
    initPriceRows(productFormElement(), {
        onVariations() {
            const tab = document.getElementById('product-tab-variations');
            if (!tab) return;
            tab.click();
            tab.focus();
        },
    });
}

function start() {
    startDescriptionEditor();
    startPriceRows();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
