// The product list's sort select offers a column and a direction together ("price:asc"), while
// the list reads them as two query values (sort and dir). The chosen pair is written into the
// search form's two hidden fields, which the form sends when Filter is pressed. The select itself
// has no name, so it never reaches the query.
function init() {
    document.querySelectorAll('[data-products-filter]').forEach((form) => {
        const select = form.querySelector('[data-list-sort]');
        const key = form.querySelector('[data-sort-key]');
        const dir = form.querySelector('[data-sort-dir]');
        if (!select || !key || !dir) return;

        const apply = () => {
            const [column, direction] = String(select.value).split(':');
            if (!column || (direction !== 'asc' && direction !== 'desc')) return;
            key.value = column;
            dir.value = direction;
        };

        select.addEventListener('change', apply);
        form.addEventListener('submit', apply);
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
