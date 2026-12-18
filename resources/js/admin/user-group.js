// The user group page's guard against locking yourself out. The grid itself (levels, set-alls,
// tallies) is the kit's permission matrix (resources/js/ui/permission-matrix.js).
//
// On the group the admin is in themselves (data-own-group), a save that lowers any area below
// the level the group holds now stops and asks first, through the kit's confirm, opened by the
// hidden [data-group-guard-ask] button. Confirming saves; Cancel leaves the form as it is.

const RANK = { none: 0, read: 1, rw: 2 };

function levelsIn(form) {
    const out = {};
    form.querySelectorAll('.ug-seg__input:checked').forEach((input) => {
        const key = input.name.replace(/^perm\[(.*)\]$/, '$1');
        out[key] = input.value;
    });
    return out;
}

function setUp(form) {
    if (!form.hasAttribute('data-own-group')) return;
    const ask = document.querySelector(`[data-group-guard-ask][form="${form.id}"]`);
    if (!ask) return;

    let held = {};
    try {
        held = JSON.parse(form.dataset.held || '{}') || {};
    } catch (e) {
        held = {};
    }
    let confirmed = false;
    const sentence = ask.getAttribute('data-confirm-text');

    form.addEventListener('submit', (ev) => {
        if (confirmed) return;
        const now = levelsIn(form);
        const lowered = Object.keys(held).filter((key) => key in now && RANK[now[key]] < RANK[held[key]]).length;
        if (lowered === 0) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        ask.setAttribute('data-confirm-text', sentence.replace('lowers access to areas', `lowers access to ${lowered} ${lowered === 1 ? 'area' : 'areas'}`));
        ask.click();
    }, true);

    // The kit's confirm clicks the button again once confirmed; that click saves.
    ask.addEventListener('click', () => {
        if (!ask.hasAttribute('data-confirmed')) return;
        confirmed = true;
        form.requestSubmit();
    });
}

document.querySelectorAll('form[data-group-guard]').forEach(setUp);
