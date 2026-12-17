// The cart as every part of the page sees it: the header count, the cart
// panel, the cart page and the buttons that add. Every write goes through
// one queue, so answers arrive in the order the shopper acted and the last
// answer is the cart as it stands. Each answer is published as one
// `cart-updated` event; whoever draws the cart draws that answer and never
// works out a state or a total itself.

/** States of a line that cannot be bought and are listed last. */
export const OFF = ['out', 'variation', 'gone'];

export const isOff = (line) => OFF.includes(line.state);

/** Lines that can be bought, in cart order, then the ones that cannot. */
export function byState(lines) {
    return lines.filter((l) => !isOff(l)).concat(lines.filter((l) => isOff(l)));
}

/** A group's lines in the cart's order, those that cannot be bought last. */
export function linesOf(group, lines) {
    const byId = new Map(lines.map((l) => [l.id, l]));
    return byState(group.lines.map((id) => byId.get(id)).filter(Boolean));
}

/** Groups that still hold a line. */
export function shownGroups(groups, lines) {
    return (groups || []).filter((g) => linesOf(g, lines).length > 0);
}

/** Lines no group took get a heading only beside other groups. */
export function groupTitle(group, groups, lines) {
    return group.label || (shownGroups(groups, lines).length > 1 ? 'Other items' : '');
}

/** Every line in the order it is read. */
export function readingOrder(lines, groups) {
    if (groups && groups.length) {
        return shownGroups(groups, lines).flatMap((g) => linesOf(g, lines));
    }
    return byState(lines);
}

/** Moves one line to the front of a list, if it is there. */
export function first(lines, id) {
    const at = lines.findIndex((l) => l.id === id);
    if (at < 1) return lines;
    return [lines[at], ...lines.slice(0, at), ...lines.slice(at + 1)];
}

export function plusDisabled(line) {
    return line.max !== null && line.max !== undefined && line.quantity >= line.max;
}

/** A typed quantity as core takes it: whole, at least one, raising stops at what is left. */
export function clampQty(line, value) {
    let qty = Math.floor(Number(value));
    if (!Number.isFinite(qty) || qty < 1) qty = 1;
    // A line already over what is left can only come down.
    if (line.max !== null && line.max !== undefined && qty > line.max && qty > line.quantity) {
        qty = Math.max(line.quantity, line.max);
    }
    return qty;
}

/** How many lines are ticked to order. */
export function tickedCount(lines) {
    return lines.filter((l) => l.selected).length;
}

// ---------- talking to core ----------

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

/** A JSON request to core. Never throws: a lost connection answers status 0. */
export async function send(url, method = 'GET', body) {
    try {
        const resp = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
            },
            body: body === undefined || body === null ? undefined : JSON.stringify(body),
            credentials: 'same-origin',
            // Never a copy the browser kept: going back would show an old cart.
            cache: 'no-store',
        });
        let data = {};
        try {
            data = await resp.json();
        } catch {
            data = {};
        }
        return { ok: resp.ok, status: resp.status, data };
    } catch {
        return { ok: false, status: 0, data: {} };
    }
}

let queue = Promise.resolve();

/** Runs a write after every write before it. */
export function enqueue(task) {
    const run = queue.then(task, task);
    queue = run.catch(() => {});
    return run;
}

/** Settles once every write asked for so far has its answer. */
export function idle() {
    return queue;
}

/**
 * Tells the page what the cart now is. `source` names who asked, so a
 * part that already drew the answer can skip it.
 */
export function publish(data, source = '') {
    if (!data || data.count === undefined) return;
    const lines = Array.isArray(data.lines) ? data.lines : (Array.isArray(data.items) ? data.items : undefined);
    window.dispatchEvent(new CustomEvent('cart-updated', {
        detail: { count: data.count, subtotal: data.subtotal, lines, groups: data.groups, source },
    }));
}

/**
 * The cart as the server has it, published. Null when it could not be read.
 * Read in its turn, so an answer from before a write is never drawn after it.
 */
export function refresh(source = '') {
    return enqueue(async () => {
        const { ok, data } = await send('/cart/mini');
        if (!ok || data.count === undefined) return null;
        publish(data, source);
        return data;
    });
}

/** Why core refused, in its own words when it gave them. */
export function reason(status, data) {
    if (status === 0) return 'Please check your connection and try again.';
    if (status === 419) return 'This page has expired. Please reload it and try again.';
    if (status === 422 && data && data.message) return data.message;
    return 'Please try again.';
}

/**
 * Adds a product. Two quick adds are both sent, one after the other.
 * Resolves with { ok: true, data } (core's answer, already published) or
 * { ok: false, message }.
 */
export function add({ productId, quantity = 1, variantId = null }, source = '') {
    return enqueue(async () => {
        const { ok, status, data } = await send('/cart/add', 'POST', {
            product_id: Number(productId),
            quantity: Number(quantity) || 1,
            variant_id: variantId || null,
        });
        if (ok && data.success) {
            publish(data, source);
            return { ok: true, data };
        }
        return { ok: false, message: reason(status, data) };
    });
}

/** Asks the page to show the cart panel, with the line just added first. */
export function added(data, opener = null) {
    window.dispatchEvent(new CustomEvent('cart-added', { detail: { lineId: data.line_id ?? null, opener } }));
}

/** A short message in the box at the cart icon. */
export function notify(title, text = '', opener = null) {
    window.dispatchEvent(new CustomEvent('cart-message', { detail: { title, text, opener } }));
}
