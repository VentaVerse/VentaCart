/**
 * The dashboard's sales period picker, over the UI kit's chart.
 *
 * The picker is progressive enhancement over real links: without script the
 * seven controls reload the page with ?range= and the server draws that
 * period; with script the click is intercepted, the period is fetched from
 * the sales-series endpoint, and the chart is redrawn in place from the same
 * numbers the server would have drawn (SalesPlot::chart). The active control
 * moves the instant it is chosen and the chart follows when its data lands;
 * fetched periods are held for the visit, and the last choice is remembered
 * and restored on the next visit.
 *
 * Every figure and every money string arrives finished from the server, since
 * currency formatting belongs to the store's own configuration.
 */
import { mountCharts } from '../ui/chart.js';

const RANGE_KEY = 'vSalesRange';

function text(tag, value, className) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    el.textContent = value;
    return el;
}

/**
 * A fresh chart figure for a period, made from the one on the page, so the kit's own markup is
 * kept: the keys, the JSON the kit's chart script reads, and the table that carries the same
 * numbers for screen readers. Returns null when the period has nothing to draw.
 */
function rebuild(figure, chart, caption) {
    if (!chart || !Array.isArray(chart.labels) || chart.labels.length === 0) return null;

    const data = JSON.parse(figure.querySelector('script[data-chart-data]').textContent);
    const fresh = figure.cloneNode(true);
    const decimals = Number.isInteger(data.decimals) ? data.decimals : 0;
    const number = new Intl.NumberFormat(undefined, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    const show = (v) => (v === null || v === undefined ? '' : (data.prefix || '') + number.format(v) + (data.suffix || ''));

    fresh.classList.remove('is-drawn');
    fresh.querySelector('[data-chart-plot]').textContent = '';
    const readout = fresh.querySelector('[data-chart-readout]');
    if (readout) readout.hidden = true;

    // The keys: one per line, only when there is more than one.
    fresh.querySelector('.chart__keys')?.remove();
    if (chart.series.length > 1) {
        const keys = document.createElement('ul');
        keys.className = 'chart__keys';
        chart.series.forEach((one, i) => keys.appendChild(text('li', one.label, 'chart__key chart__key--' + (i + 1))));
        fresh.querySelector('.chart__plot').before(keys);
    }

    data.labels = chart.labels;
    data.series = chart.series;
    fresh.querySelector('script[data-chart-data]').textContent = JSON.stringify(data);

    const table = fresh.querySelector('.chart__table table');
    if (table) {
        table.querySelector('caption').textContent = caption;
        const head = table.querySelector('thead tr');
        head.replaceChildren(head.firstElementChild);
        chart.series.forEach((one) => {
            const th = text('th', one.label, 'num');
            th.scope = 'col';
            head.appendChild(th);
        });
        const body = table.querySelector('tbody');
        body.replaceChildren();
        chart.labels.forEach((label, i) => {
            const tr = document.createElement('tr');
            const th = text('th', label);
            th.scope = 'row';
            tr.appendChild(th);
            chart.series.forEach((one) => tr.appendChild(text('td', show(one.values[i]), 'num mono')));
            body.appendChild(tr);
        });
    }

    return fresh;
}

function mountRange(nav) {
    const holder = document.querySelector('[data-sales-chart]');
    const endpoint = nav.dataset.rangeEndpoint;
    const note = document.querySelector('[data-sales-period]');
    const nowLabel = document.querySelector('[data-sales-now-label]');
    const nowValue = document.querySelector('[data-sales-now-value]');
    const links = Array.from(nav.querySelectorAll('[data-range]'));
    const cache = new Map();

    if (!holder || !endpoint || links.length === 0) return;

    let applied = links.find((link) => link.getAttribute('aria-current') === 'page')?.dataset.range ?? null;
    let want = applied;

    function activate(range) {
        links.forEach((link) => {
            if (link.dataset.range === range) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    function remember(range) {
        try { localStorage.setItem(RANGE_KEY, range); } catch (e) { /* private mode */ }
    }

    function address(range) {
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('range', range);
            window.history.replaceState(null, '', url);
        } catch (e) { /* leave the address as it is */ }
    }

    function linkFor(range) {
        return links.find((link) => link.dataset.range === range);
    }

    function apply(range, p) {
        const figure = holder.querySelector('figure');
        const fresh = figure && figure.hasAttribute('data-chart') ? rebuild(figure, p.chart, 'Revenue, ' + p.title) : null;

        // A period with nothing to draw, or a page whose chart is its empty state: the server
        // draws it.
        if (!fresh) {
            window.location.href = linkFor(range)?.href ?? window.location.href;
            return;
        }

        applied = range;
        figure.replaceWith(fresh);
        mountCharts(holder);
        if (note) note.textContent = p.title;
        if (nowLabel && p.nowRead) nowLabel.textContent = p.nowRead.label;
        if (nowValue && p.nowRead) nowValue.textContent = p.nowRead.value;
    }

    function show(range) {
        if (!linkFor(range)) return;

        want = range;
        activate(range);
        remember(range);
        address(range);

        const held = cache.get(range);
        if (held) {
            apply(range, held);
            return;
        }

        fetch(endpoint + '?range=' + encodeURIComponent(range), { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((p) => {
                cache.set(range, p);
                if (want === range) apply(range, p);
            })
            .catch(() => {
                // The fetch failed, so the picker returns to the period the chart actually holds
                // rather than claiming one it does not.
                if (want === range) {
                    want = applied;
                    activate(applied);
                    remember(applied);
                    address(applied);
                }
            });
    }

    links.forEach((link) => {
        link.addEventListener('click', (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
            event.preventDefault();
            if (link.dataset.range !== applied || want !== applied) show(link.dataset.range);
        });
    });

    // An explicit ?range= in the address is already drawn and becomes the remembered choice.
    // Otherwise the remembered choice is restored.
    if (new URLSearchParams(window.location.search).get('range')) {
        remember(applied);
    } else {
        let stored = null;
        try { stored = localStorage.getItem(RANGE_KEY); } catch (e) { /* private mode */ }
        if (stored && stored !== applied) show(stored);
    }
}

function init() {
    document.querySelectorAll('[data-range-picker]').forEach(mountRange);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
