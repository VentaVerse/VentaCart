/** The one DOM helper the library builds every element with. */

export function h(tag, attrs = {}, ...kids) {
    const el = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([key, value]) => {
        if (value === null || value === undefined || value === false) return;
        if (key === 'class') el.className = value;
        else if (key === 'text') el.textContent = value;
        else if (key.startsWith('on') && typeof value === 'function') el.addEventListener(key.slice(2), value);
        else el.setAttribute(key, value === true ? '' : value);
    });
    kids.flat().forEach((kid) => {
        if (kid === null || kid === undefined || kid === false) return;
        el.append(typeof kid === 'object' ? kid : String(kid));
    });
    return el;
}
