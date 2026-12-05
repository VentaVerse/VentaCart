/*
 * The Specials & Discounts lists on a product page: Add a row and Remove one. Without this
 * script each list shows its spare row to fill in, and a row cleared of every box is dropped on
 * save. With it the spare row stays hidden (still in the form, and blank, so it is dropped) until
 * Add, and an empty list shows its empty state. A new row takes a key no row of its list has, so
 * each row keeps the key its errors come back under. Every change raises a bubbling input event,
 * so the page's dirty check sees it.
 *
 * The pure helpers are exported for tests; initPriceRows() wires a page.
 */

/** The form a new row's boxes name until its first edit; no element has this id. */
export const PENDING = 'price-row-pending';

/** The key placeholder in a row template. */
export const KEY_MARK = /__i__/g;

/** A template row's markup with its key filled in. */
export function rowMarkup(template, key) {
    return String(template).replace(KEY_MARK, String(key));
}

/** The first key at or after `start` that none of `taken` uses. */
export function freeKey(start, taken) {
    const used = new Set(Array.from(taken || [], (key) => String(key)));
    let key = Number.isFinite(start) && start >= 0 ? Math.floor(start) : 0;
    while (used.has(String(key))) key += 1;
    return key;
}

/** The unit shown beside the value box for a price type: the currency symbol or %. */
export function unitFor(type, units) {
    return units && Object.prototype.hasOwnProperty.call(units, type) ? units[type] : null;
}

/** Reads a list's units attribute; anything unreadable is no units. */
export function readUnits(text) {
    try {
        const units = JSON.parse(text || '{}');
        return units && typeof units === 'object' ? units : {};
    } catch (e) {
        return {};
    }
}

function all(selector, scope) {
    return Array.prototype.slice.call(scope.querySelectorAll(selector));
}

function changed(el) {
    const form = el && el.closest('form');
    if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
}

function shownRow(from, step) {
    let row = from;
    while ((row = row[step])) {
        if (row.hasAttribute('data-price-row') && !row.hidden) return row;
    }
    return null;
}

function setUpList(list) {
    const rows = list.querySelector('[data-price-rows]');
    const template = list.querySelector('[data-price-template]');
    const add = list.querySelector('[data-price-add]');
    const empty = list.querySelector('[data-price-empty]');
    if (!rows || !template || !add) return;
    let next = parseInt(list.getAttribute('data-next-key'), 10) || 0;

    function sync() {
        const shown = all('[data-price-row]', rows).filter((row) => !row.hidden);
        if (empty) empty.hidden = shown.length > 0;
    }

    all('[data-price-blank]', rows).forEach((row) => { row.hidden = true; });
    all('[data-price-remove]', list).forEach((button) => { button.hidden = false; });
    add.hidden = false;
    sync();

    add.addEventListener('click', () => {
        let row = rows.querySelector('[data-price-blank][hidden]');
        if (row) {
            row.hidden = false;
        } else {
            const taken = all('[name]', rows)
                .map((box) => (/^\w+\[(\d+)\]/.exec(box.getAttribute('name')) || [])[1])
                .filter((key) => key !== undefined);
            next = freeKey(next, taken);
            const holder = document.createElement('tbody');
            holder.innerHTML = rowMarkup(template.innerHTML, next);
            next += 1;
            row = holder.querySelector('[data-price-row]');
            const remove = row.querySelector('[data-price-remove]');
            if (remove) remove.hidden = false;
            // A new row joins the form on its first edit: until then its boxes belong to no
            // form, so a row added and left blank is not an unsaved change.
            row.setAttribute('data-price-pending', '');
            all('select, input', row).forEach((control) => control.setAttribute('form', PENDING));
            rows.appendChild(row);
        }
        sync();
        changed(rows);
        const first = row.querySelector('select, input');
        if (first) first.focus();
    });

    // Focus goes to the row that takes the removed one's place, else the one above it, else Add.
    rows.addEventListener('click', (ev) => {
        const remove = ev.target.closest('[data-price-remove]');
        if (!remove) return;
        const row = remove.closest('[data-price-row]');
        const note = row.nextElementSibling;
        if (note && note.hasAttribute('data-price-note')) note.remove();
        const after = shownRow(row, 'nextElementSibling') || shownRow(row, 'previousElementSibling');
        if (row.hasAttribute('data-price-blank')) {
            // The page's spare row goes back to blank and out of sight, so the form is as it
            // loaded and Add can show it again.
            all('select, input:not([type=hidden])', row).forEach((control) => {
                if (control.tagName === 'SELECT') {
                    all('option', control).forEach((option) => { option.selected = option.defaultSelected; });
                } else {
                    control.value = control.defaultValue;
                    if (control.type === 'date' || control.type === 'time') control.toggleAttribute('data-empty', control.value === '');
                }
            });
            const type = row.querySelector('[data-price-type]');
            if (type) type.dispatchEvent(new Event('change', { bubbles: true }));
            row.hidden = true;
        } else {
            row.remove();
        }
        sync();
        changed(rows);
        const target = after ? after.querySelector('select:not([disabled]), input:not([type=hidden])') : null;
        (target || add).focus();
    });

    // A pending row joins the form before the form hears of its first edit (this listener sits
    // below the form, so it runs first).
    function join(ev) {
        const row = ev.target.closest && ev.target.closest('[data-price-pending]');
        if (!row) return;
        row.removeAttribute('data-price-pending');
        all('[form="' + PENDING + '"]', row).forEach((control) => control.removeAttribute('form'));
    }
    rows.addEventListener('input', join);
    rows.addEventListener('change', join);

    // An empty date or time box shows its pattern in the muted ink.
    rows.addEventListener('input', (ev) => {
        const box = ev.target;
        if (box.matches && box.matches('input[type=date], input[type=time]')) box.toggleAttribute('data-empty', box.value === '');
    });

    // The unit beside Value follows the price type.
    rows.addEventListener('change', (ev) => {
        const type = ev.target.closest('[data-price-type]');
        if (!type) return;
        const cell = type.closest('.pprice');
        const unit = cell ? cell.querySelector('.affix__part') : null;
        const text = unitFor(type.value, readUnits(list.getAttribute('data-price-units')));
        if (unit && text !== null) unit.textContent = text;
    });
}

/**
 * Wires every pricing list under `root`. `onVariations` opens the page's Variations tab from the
 * summary's Edit Variations button, which stays hidden without it.
 */
export function initPriceRows(root, { onVariations = null } = {}) {
    if (!root) return;
    if (typeof onVariations === 'function') {
        all('[data-price-variations]', root.ownerDocument || document).forEach((button) => {
            button.hidden = false;
            button.addEventListener('click', () => onVariations());
        });
    }
    all('[data-price-list]', root).forEach(setUpList);
}
