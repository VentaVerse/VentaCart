// A section of the home page list (resources/views/admin/storefront/home-page/form.blade.php).
//
// Lists the page draws in full (slides, hand-picked products, picked categories and brands) are grown,
// reordered and trimmed here by copying their <template>, so the kit's save bar sees every field
// from the moment the page loads. A product row's source shows only the fields that source uses.
// Slide and banner images come from the media library through one bare picker, aimed at the
// item whose button opened it, and each shows the size it is drawn at. Every real change raises
// input on the form so the save bar follows.

const form = document.querySelector('form[data-home-section]');

function touch() {
    form?.dispatchEvent(new Event('input', { bubbles: true }));
}

function listOf(name) {
    return form.querySelector(`[data-repeat="${name}"]`);
}

function refreshList(list) {
    const items = [...list.querySelectorAll(':scope > [data-repeat-item]')];
    items.forEach((item, index) => {
        const up = item.querySelector('[data-repeat-up]');
        const down = item.querySelector('[data-repeat-down]');
        if (up) up.disabled = index === 0;
        if (down) down.disabled = index === items.length - 1;
    });

    const name = list.dataset.repeat;
    const empty = form.querySelector(`[data-repeat-empty="${name}"]`);
    if (empty) empty.hidden = items.length > 0;

    const max = Number(list.dataset.repeatMax || 0);
    const add = form.querySelector(`[data-repeat-add="${name}"]`);
    if (add && max) add.disabled = items.length >= max;

    return items;
}

/** A copy of the list's template, ready to fill in, or null when the list is full. */
function newItem(name) {
    const list = listOf(name);
    const template = form.querySelector(`template[data-repeat-template="${name}"]`);
    if (!list || !template) return null;

    const max = Number(list.dataset.repeatMax || 0);
    if (max && list.querySelectorAll(':scope > [data-repeat-item]').length >= max) return null;

    const next = Number(list.dataset.repeatNext || 0);
    list.dataset.repeatNext = String(next + 1);

    const holder = document.createElement('div');
    holder.innerHTML = template.innerHTML.replaceAll('__i__', String(next));

    return holder.querySelector('[data-repeat-item]');
}

function addTo(name, item) {
    const list = listOf(name);
    list.appendChild(item);
    refreshList(list);
    touch();
}

function wireLists() {
    form.querySelectorAll('[data-repeat]').forEach(refreshList);

    form.addEventListener('click', (event) => {
        const button = event.target.closest('[data-repeat-up], [data-repeat-down], [data-repeat-remove], [data-repeat-add]');
        if (!button || button.disabled) return;

        if (button.dataset.repeatAdd !== undefined) {
            const item = newItem(button.dataset.repeatAdd);
            if (item) {
                addTo(button.dataset.repeatAdd, item);
                item.querySelector('input:not([type="hidden"]), button')?.focus();
            }
            return;
        }

        const item = button.closest('[data-repeat-item]');
        const list = item?.parentElement;
        if (!item || !list) return;

        if (button.dataset.repeatRemove !== undefined) {
            const after = item.nextElementSibling || item.previousElementSibling;
            item.remove();
            refreshList(list);
            (after?.querySelector('[data-repeat-remove]') || form.querySelector(`[data-repeat-add="${list.dataset.repeat}"]`))?.focus();
        } else if (button.dataset.repeatUp !== undefined && item.previousElementSibling) {
            list.insertBefore(item, item.previousElementSibling);
            refreshList(list);
            (button.disabled ? item.querySelector('[data-repeat-down]') : button)?.focus();
        } else if (button.dataset.repeatDown !== undefined && item.nextElementSibling) {
            list.insertBefore(item.nextElementSibling, item);
            refreshList(list);
            (button.disabled ? item.querySelector('[data-repeat-up]') : button)?.focus();
        } else {
            return;
        }
        touch();
    });
}

function wireSource() {
    const select = form.querySelector('[data-home-source]');
    if (!select) return;

    const apply = () => {
        const source = select.value;
        form.querySelectorAll('[data-source-show]').forEach((el) => { el.hidden = el.dataset.sourceShow !== source; });
        form.querySelectorAll('[data-source-hide]').forEach((el) => { el.hidden = el.dataset.sourceHide === source; });
    };
    select.addEventListener('change', apply);
    apply();
}

/** Adds one picked product, category or brand to its list, unless it is there already. */
function pick(name, id, label, note = '') {
    const list = listOf(name);
    if (!list || !id) return false;
    if (list.querySelector(`[data-pick-id="${CSS.escape(String(id))}"]`)) return false;

    const item = newItem(name);
    if (!item) return false;

    item.dataset.pickId = String(id);
    item.querySelector('input[type="hidden"]').value = String(id);
    item.querySelector('[data-pick-name]').textContent = label;
    if (note) {
        const span = document.createElement('span');
        span.className = 'hpick__note';
        span.textContent = note;
        item.querySelector('[data-pick-name]').after(span);
    }
    addTo(name, item);

    return true;
}

/** Lists filled from a select (categories, brands): the chosen option joins the list with Add. */
function wirePickAdds() {
    form.querySelectorAll('[data-pick-add]').forEach((select) => {
        const name = select.dataset.pickAdd;
        const button = form.querySelector(`[data-pick-add-button="${name}"]`);
        if (!button) return;

        // Choosing what to add is not a change to the section.
        select.addEventListener('input', (event) => event.stopPropagation());
        select.addEventListener('change', (event) => event.stopPropagation());

        button.addEventListener('click', () => {
            const option = select.selectedOptions[0];
            if (!option || !option.value) {
                select.focus();
                return;
            }
            const note = option.dataset.note || '';
            const label = note ? option.textContent.replace(` ${note}`, '').trim() : option.textContent.trim();
            pick(name, option.value, label, note);
            select.value = '';
        });
    });
}

function wireProductPicker() {
    const box = form.querySelector('[data-product-picker]');
    if (!box) return;

    const search = box.querySelector('[data-picker-search]');
    const results = box.querySelector('[data-picker-results]');
    const status = box.querySelector('[data-picker-status]');
    let timer = null;
    let asked = 0;

    const show = (products) => {
        results.replaceChildren();
        products.forEach((product) => {
            const li = document.createElement('li');
            const choose = document.createElement('button');
            choose.type = 'button';
            choose.className = 'hresult';
            const name = document.createElement('span');
            name.className = 'hresult__name';
            name.textContent = product.name;
            const sku = document.createElement('span');
            sku.className = 'hresult__note mono';
            sku.textContent = [product.sku, product.active ? '' : '(off)'].filter(Boolean).join(' ');
            choose.append(name, sku);
            choose.addEventListener('click', () => {
                const note = [product.sku, product.active ? '' : '(off)'].filter(Boolean).join(' ');
                const added = pick('products', product.id, product.name, note);
                status.textContent = added ? `${product.name} added.` : `${product.name} is already in the list, or the list is full.`;
            });
            li.appendChild(choose);
            results.appendChild(li);
        });
        results.hidden = products.length === 0;
    };

    const find = async (term) => {
        const ticket = ++asked;
        try {
            const url = new URL(box.dataset.searchUrl, window.location.origin);
            url.searchParams.set('q', term);
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (ticket !== asked) return;
            if (!response.ok) throw new Error(String(response.status));
            const answer = await response.json();
            const products = Array.isArray(answer.data) ? answer.data : [];
            show(products);
            status.textContent = products.length ? '' : 'No products match.';
        } catch (e) {
            if (ticket !== asked) return;
            show([]);
            status.textContent = 'The search did not answer. Try again.';
        }
    };

    // What is typed here is a search, not part of the section.
    search.addEventListener('input', (event) => {
        event.stopPropagation();
        clearTimeout(timer);
        const term = search.value.trim();
        if (term === '') {
            asked++;
            show([]);
            status.textContent = '';
            return;
        }
        timer = setTimeout(() => find(term), 250);
    });
    search.addEventListener('change', (event) => event.stopPropagation());
    // Enter in the search must not submit the section.
    search.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            clearTimeout(timer);
            if (search.value.trim() !== '') find(search.value.trim());
        }
    });
}

/** The banner size and each photo's own size: a smaller photo is marked too small. */
function bannerSize() {
    const width = Number(form.querySelector('[data-banner-width]')?.value || 0);
    const height = Number(form.querySelector('[data-banner-height]')?.value || 0);
    return { width, height };
}

function markSize(item) {
    const { width, height } = bannerSize();
    const input = item.querySelector('[data-banner-image]');
    const target = item.querySelector('[data-banner-target]');
    const small = item.querySelector('[data-banner-small]');
    if (target) target.textContent = width && height ? `${width} x ${height}` : '';
    if (!input || !small) return;
    const pw = Number(input.dataset.photoWidth || 0);
    const ph = Number(input.dataset.photoHeight || 0);
    const tooSmall = input.value !== '' && pw > 0 && ph > 0 && (pw < width || ph < height);
    small.textContent = tooSmall ? `${pw} x ${ph}, too small` : '';
    small.hidden = !tooSmall;
}

function wireBannerImages() {
    const picker = form.querySelector('[data-media-picker="__banner_image"]');
    if (!picker) return;
    let item = null;
    const markAll = () => form.querySelectorAll('[data-banner-image]').forEach((input) => markSize(input.closest('[data-repeat-item]')));

    form.addEventListener('click', (event) => {
        const button = event.target.closest('[data-banner-pick]');
        if (!button) return;
        item = button.closest('[data-repeat-item]');
        picker.dispatchEvent(new CustomEvent('media:open', { detail: { from: button } }));
    });

    picker.addEventListener('media:picked', (event) => {
        // The picker's own nudge to the form came before the item holds the path; the input
        // raised at the end of this handler carries the real change.
        const path = event.detail?.paths?.[0] || '';
        const file = event.detail?.files?.[0] || null;
        if (!item || !path) return;

        const input = item.querySelector('[data-banner-image]');
        input.value = path;
        input.dataset.photoWidth = file?.width ? String(file.width) : '';
        input.dataset.photoHeight = file?.height ? String(file.height) : '';
        const thumb = item.querySelector('[data-banner-thumb]');
        thumb.src = file?.thumb || file?.url || '';
        thumb.hidden = thumb.src === '';
        item.querySelector('[data-banner-none]').hidden = !thumb.hidden;
        const button = item.querySelector('[data-banner-pick]');
        if (button) button.lastChild.textContent = 'Change image';
        markSize(item);
        item = null;
        touch();
    });

    form.querySelectorAll('[data-banner-width], [data-banner-height]').forEach((input) => input.addEventListener('input', markAll));
    // A banner added from the template shows the size too.
    form.addEventListener('click', (event) => { if (event.target.closest('[data-repeat-add]')) markAll(); });
    markAll();
}

if (form) {
    wireLists();
    wireSource();
    wirePickAdds();
    wireProductPicker();
    wireBannerImages();
}
