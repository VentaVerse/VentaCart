// The category list, arranged by hand. A row carries its level (data-depth); a category's
// subcategories are the rows right below it that sit deeper, and they always move with it.
//
// Drag a row's handle: where it is dropped sets its place, how far left or right sets its
// level, from the top level down to one level under the row above. On the focused handle the
// arrow keys move it: Up and Down among its siblings, Right under the sibling above, Left one
// level out. Nothing is saved until Save order: each move rewrites the order form's one field,
// every category in display order with its level, as JSON ([[id, level], ...]), and tells the
// form it changed, so the kit's save pattern raises the save bar and guards the page. A move
// that puts every row back where it was leaves the form clean again.

// One level's indent when the stylesheet's own step (--tree-step) cannot be read.
const INDENT = 24;

function init() {
    const form = document.querySelector('[data-category-order]');
    const field = form ? form.querySelector('input[name="order"]') : null;
    const first = document.querySelector('tr[data-category]');
    if (!form || !field || !first) return;
    const body = first.parentNode;
    const status = document.querySelector('[data-category-status]');

    const rows = () => Array.from(body.querySelectorAll('tr[data-category]'));
    const depthOf = (tr) => parseInt(tr.getAttribute('data-depth'), 10) || 0;
    const nameOf = (tr) => {
        const link = tr.querySelector('[data-category-name]');
        return link ? link.textContent.trim() : 'Category';
    };

    // The indent of one level as drawn, so a phone's narrower steps move the same as they look.
    function indent() {
        const name = first.querySelector('.tree-name');
        const px = name ? parseFloat(getComputedStyle(name).getPropertyValue('--tree-step')) : NaN;
        return px > 0 ? px : INDENT;
    }

    function say(text) {
        if (!status) return;
        status.textContent = '';
        window.setTimeout(() => { status.textContent = text; }, 30);
    }

    /** The row and its subcategories, in order. */
    function block(tr) {
        const all = rows();
        const at = all.indexOf(tr);
        const depth = depthOf(tr);
        const out = [tr];
        for (let i = at + 1; i < all.length && depthOf(all[i]) > depth; i++) out.push(all[i]);
        return out;
    }

    /**
     * After a move: each row's parent, its full path and its parent's subcategory count follow
     * the new tree, and the order goes to the form.
     */
    function changed() {
        const stack = [];
        const paths = [];
        const counts = {};
        const order = [];
        rows().forEach((tr) => {
            const depth = depthOf(tr);
            stack.length = depth;
            paths.length = depth;
            const parent = depth > 0 ? stack[depth - 1] : '0';
            const path = depth > 0 ? paths[depth - 1] + ' > ' + nameOf(tr) : nameOf(tr);
            stack[depth] = tr.getAttribute('data-category');
            paths[depth] = path;
            tr.setAttribute('data-parent', parent);
            counts[parent] = (counts[parent] || 0) + 1;
            order.push([parseInt(tr.getAttribute('data-category'), 10), depth]);

            let desc = tr.querySelector('[data-path]');
            if (depth === 0) {
                if (desc) desc.remove();
            } else {
                if (!desc) {
                    desc = document.createElement('span');
                    desc.className = 'who__desc';
                    desc.setAttribute('data-path', '');
                    tr.querySelector('.tree-name').appendChild(desc);
                }
                desc.textContent = path;
            }
        });
        rows().forEach((tr) => {
            const children = tr.querySelector('[data-children]');
            if (children) children.textContent = String(counts[tr.getAttribute('data-category')] || 0);
        });
        field.value = JSON.stringify(order);
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    /** Puts a block before a row (or at the end) and shifts its levels. */
    function place(list, before, depth) {
        const shift = depth - depthOf(list[0]);
        list.forEach((tr) => {
            body.insertBefore(tr, before || null);
            tr.setAttribute('data-depth', String(depthOf(tr) + shift));
        });
        changed();
    }

    // ---- dragging --------------------------------------------------------------------------
    let drag = null;

    function clearLine() {
        rows().forEach((r) => {
            r.classList.remove('is-drop-before', 'is-drop-after');
            r.style.removeProperty('--drop-depth');
        });
    }

    /** The drop line, drawn at the place and level the row would land. */
    function marker(prev, next, depth) {
        clearLine();
        const anchor = next || prev;
        if (!anchor) return;
        anchor.classList.add(next ? 'is-drop-before' : 'is-drop-after');
        anchor.style.setProperty('--drop-depth', String(Math.min(depth, 6)));
    }

    body.addEventListener('pointerdown', (ev) => {
        const handle = ev.target.closest('[data-category-handle]');
        if (!handle || ev.button > 0) return;
        ev.preventDefault();
        const tr = handle.closest('tr[data-category]');
        handle.setPointerCapture?.(ev.pointerId);
        const list = block(tr);
        drag = { block: list, startX: ev.clientX, base: depthOf(tr), target: null };
        list.forEach((r) => r.classList.add('is-dragging'));
        document.body.classList.add('is-arranging');
    });

    body.addEventListener('pointermove', (ev) => {
        if (!drag) return;
        const others = rows().filter((r) => !drag.block.includes(r));
        let index = others.length;
        for (let i = 0; i < others.length; i++) {
            const box = others[i].getBoundingClientRect();
            if (ev.clientY < box.top + box.height / 2) { index = i; break; }
        }
        const prev = others[index - 1];
        const next = others[index];
        const max = prev ? depthOf(prev) + 1 : 0;
        const min = next ? Math.min(depthOf(next), max) : 0;
        const wanted = drag.base + Math.round((ev.clientX - drag.startX) / indent());
        const depth = Math.max(min, Math.min(max, wanted));
        drag.target = { before: next || null, depth };
        marker(prev, next, depth);

        // Near the edge of the window, keep the list moving.
        if (ev.clientY < 70) window.scrollBy(0, -14);
        else if (ev.clientY > window.innerHeight - 70) window.scrollBy(0, 14);
    });

    function end() {
        if (!drag) return;
        const { block: list, target } = drag;
        list.forEach((r) => r.classList.remove('is-dragging'));
        document.body.classList.remove('is-arranging');
        clearLine();
        drag = null;
        if (!target) return;
        // Dropped where it already was, at its own level: nothing moves.
        const after = list[list.length - 1].nextElementSibling;
        if ((target.before === after || target.before === null && after === null) && target.depth === depthOf(list[0])) return;
        place(list, target.before, target.depth);
        say(nameOf(list[0]) + ' moved. Save to keep the new order.');
    }

    body.addEventListener('pointerup', end);
    body.addEventListener('pointercancel', end);
    body.addEventListener('lostpointercapture', end);

    // ---- the keyboard ----------------------------------------------------------------------
    function siblingBefore(tr) {
        const all = rows();
        const depth = depthOf(tr);
        for (let i = all.indexOf(tr) - 1; i >= 0; i--) {
            const d = depthOf(all[i]);
            if (d === depth) return all[i];
            if (d < depth) return null;
        }
        return null;
    }

    function siblingAfter(tr) {
        const all = rows();
        const list = block(tr);
        const after = all[all.indexOf(list[list.length - 1]) + 1];
        return after && depthOf(after) === depthOf(tr) ? after : null;
    }

    /** The row right after a block, or null at the end. */
    function afterBlock(list) {
        const all = rows();
        return all[all.indexOf(list[list.length - 1]) + 1] || null;
    }

    const moves = {
        ArrowUp(tr) {
            const sibling = siblingBefore(tr);
            if (!sibling) return false;
            place(block(tr), sibling, depthOf(tr));
            say(nameOf(tr) + ' moved up.');
            return true;
        },
        ArrowDown(tr) {
            const sibling = siblingAfter(tr);
            if (!sibling) return false;
            place(block(tr), afterBlock(block(sibling)), depthOf(tr));
            say(nameOf(tr) + ' moved down.');
            return true;
        },
        // Under the sibling above, as its last subcategory.
        ArrowRight(tr) {
            const sibling = siblingBefore(tr);
            if (!sibling) return false;
            const list = block(tr);
            place(list, afterBlock(list), depthOf(tr) + 1);
            say(nameOf(tr) + ' is now under ' + nameOf(sibling) + '.');
            return true;
        },
        // One level out, right after its parent's branch.
        ArrowLeft(tr) {
            const depth = depthOf(tr);
            if (depth === 0) return false;
            const all = rows();
            let parent = null;
            for (let i = all.indexOf(tr) - 1; i >= 0; i--) {
                if (depthOf(all[i]) === depth - 1) { parent = all[i]; break; }
            }
            if (!parent) return false;
            const list = block(tr);
            const parentBlock = block(parent).filter((r) => !list.includes(r));
            const rest = all.filter((r) => !list.includes(r));
            place(list, rest[rest.indexOf(parentBlock[parentBlock.length - 1]) + 1] || null, depth - 1);
            say(nameOf(tr) + ' moved out a level.');
            return true;
        },
    };

    body.addEventListener('keydown', (ev) => {
        const handle = ev.target.closest('[data-category-handle]');
        const move = moves[ev.key];
        if (!handle || !move) return;
        ev.preventDefault();
        if (move(handle.closest('tr[data-category]'))) handle.focus();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
