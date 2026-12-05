// The user group page's permission marks and its guard against locking yourself out.
//
// Marks: a button with data-mark="on" or "off" ticks or clears every permission box in its
// nearest [data-mark-scope], or in the whole form (Grant all and Clear all, in the sheet's head).
// Each changed box fires change, so the dirty check and the counts follow.
//
// Guard: on the group the admin is in themselves (data-own-group), a save that clears any
// permission the group holds now stops and asks first, through the kit's confirm, opened by the
// hidden [data-group-guard-ask] button. Confirming saves; Cancel leaves the form as it is.

function boxesIn(scope) {
    return Array.from(scope.querySelectorAll('input[type="checkbox"][name="permissions[]"]:not(:disabled)'));
}

function mark(scope, on) {
    boxesIn(scope).forEach((box) => {
        if (box.checked !== on) {
            box.checked = on;
            box.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

function setUp(form) {
    form.addEventListener('click', (ev) => {
        const button = ev.target.closest('[data-mark]');
        if (!button) return;
        ev.preventDefault();
        mark(button.closest('[data-mark-scope]') ?? form, button.dataset.mark === 'on');
    });

    if (!form.hasAttribute('data-own-group')) return;
    const ask = document.querySelector(`[data-group-guard-ask][form="${form.id}"]`);
    if (!ask) return;

    let held = [];
    try {
        held = JSON.parse(form.dataset.held || '[]').map(String);
    } catch (e) {
        held = [];
    }
    let confirmed = false;
    const sentence = ask.getAttribute('data-confirm-text');

    form.addEventListener('submit', (ev) => {
        if (confirmed) return;
        const now = new Set(boxesIn(form).filter((box) => box.checked).map((box) => box.value));
        const removed = held.filter((id) => !now.has(id)).length;
        if (removed === 0) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        ask.setAttribute('data-confirm-text', sentence.replace('removes permissions', `removes ${removed} ${removed === 1 ? 'permission' : 'permissions'}`));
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
