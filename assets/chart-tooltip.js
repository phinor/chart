/**
 * Shows a box with the exact values while the reader points at a chart, taps it or moves through it with the arrow keys.
 *
 * Import `installChartTooltips` and call it once the charts are on the page. Call it again after adding charts.
 */

const NS = 'http://www.w3.org/2000/svg';
const SHAPES = '[data-chart-hover]';
const POINTER_GAP = 16;
const EDGE = 6;

/** The charts that have tooltips, each with a function that takes them away. */
const charts = new Map();

let box = null;
let guide = null;
/** What the box shows now, so that a moving pointer does not write the same rows again. */
let shown = null;

/**
 * @param {ParentNode} root
 * @returns {() => void} Removes the tooltips from every chart and leaves the page as it was.
 */
export function installChartTooltips(root = document) {
    if (!box) {
        box = element('div', 'chart-tooltip');
        box.setAttribute('role', 'status');
        box.hidden = true;
        document.body.append(box);
        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('keydown', closeOnEscape);
        // The box is fixed to the window, so it would stay behind when its chart moves.
        document.addEventListener('scroll', close, { capture: true, passive: true });
    }
    for (const [svg, remove] of charts) {
        if (!svg.isConnected) {
            if (shown?.svg === svg) {
                close();
            }
            remove();
            charts.delete(svg);
        }
    }
    for (const svg of root.querySelectorAll('svg[data-chart-tooltip]')) {
        if (!charts.has(svg)) {
            charts.set(svg, install(svg));
        }
    }

    return removeAll;
}

function removeAll() {
    if (!box) {
        return;
    }
    close();
    charts.forEach(remove => remove());
    charts.clear();
    document.removeEventListener('pointerdown', closeOutside);
    document.removeEventListener('keydown', closeOnEscape);
    document.removeEventListener('scroll', close, { capture: true });
    box.remove();
    box = null;
}

function install(svg) {
    // The browser would show a title as a second tooltip.
    const titles = [...svg.querySelectorAll(`${SHAPES} > title`)].map(title => {
        const shape = title.parentNode;
        shape.setAttribute('aria-label', title.textContent);
        title.remove();

        return () => {
            shape.removeAttribute('aria-label');
            shape.prepend(title);
        };
    });
    const point = event => pointAt(svg, event);
    const leave = event => {
        // A finger that lifts also leaves, but its box stays until the next tap.
        if (event.pointerType === 'mouse') {
            close();
        }
    };
    const key = event => step(svg, event);
    const blur = () => {
        // A tap opens this chart's box before the focus leaves the chart that had it.
        if (shown?.svg === svg) {
            close();
        }
    };

    svg.setAttribute('tabindex', '0');
    svg.addEventListener('pointermove', point);
    svg.addEventListener('pointerdown', point);
    svg.addEventListener('pointerleave', leave);
    svg.addEventListener('pointercancel', close);
    svg.addEventListener('keydown', key);
    svg.addEventListener('blur', blur);

    return () => {
        svg.removeAttribute('tabindex');
        svg.removeEventListener('pointermove', point);
        svg.removeEventListener('pointerdown', point);
        svg.removeEventListener('pointerleave', leave);
        svg.removeEventListener('pointercancel', close);
        svg.removeEventListener('keydown', key);
        svg.removeEventListener('blur', blur);
        titles.forEach(restore => restore());
    };
}

function pointAt(svg, event) {
    const at = toChart(svg, event.clientX, event.clientY);
    const hover = under(svg, event, at);
    if (!hover) {
        close();

        return;
    }

    const near = hover.g === null ? null : nearest(hover.r, at);
    const one = near && svg.dataset.chartTooltip === 'nearest';
    show(svg, hover, one ? [near] : hover.r, one ? null : near);
    place(event.clientX, event.clientY);
}

/** The hover under the pointer. Where points lie over each other, it is the one whose centre is nearest. */
function under(svg, event, at) {
    const shape = event.target.closest(SHAPES);
    if (!shape) {
        return null;
    }

    const others = document.elementsFromPoint?.(event.clientX, event.clientY) ?? [];
    const hovers = [...new Set([shape, ...others])]
        .filter(one => svg.contains(one) && one.matches(SHAPES))
        .map(read)
        .filter(Boolean);
    const distance = hover => hover.r.length ? Math.hypot(hover.r[0][4] - at.x, hover.r[0][5] - at.y) : Infinity;

    return hovers.reduce((best, one) => best && distance(best) <= distance(one) ? best : one, null);
}

/** The nearest row across, and of rows at the same place across, the nearest up or down. */
function nearest(rows, at) {
    const across = row => Math.abs(row[4] - at.x);
    const down = row => Math.abs(row[5] - at.y);

    return rows.reduce((best, row) => {
        if (!best) {
            return row;
        }
        const difference = across(row) - across(best);

        return difference < 0 || (difference === 0 && down(row) < down(best)) ? row : best;
    }, null);
}

/** Moves to the next or previous shape. A keyboard has no pointer to be near, so every row shows. */
function step(svg, event) {
    const direction = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
    // With a modifier, the arrow keys belong to the browser: Alt+Left goes back.
    if (!direction || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
        return;
    }

    // A short bar has a second shape with the same data.
    const seen = new Set();
    const stops = [...svg.querySelectorAll(SHAPES)]
        .filter(shape => !seen.has(shape.dataset.chartHover) && seen.add(shape.dataset.chartHover))
        .map(shape => ({ shape, hover: read(shape) }))
        .filter(stop => stop.hover);
    if (!stops.length) {
        return;
    }

    event.preventDefault();
    const now = shown?.svg === svg ? stops.findIndex(stop => stop.hover.key === shown.hover.key) : -1;
    const next = now === -1 ? (direction > 0 ? 0 : stops.length - 1) : Math.min(stops.length - 1, Math.max(0, now + direction));
    const { shape, hover } = stops[next];
    show(svg, hover, hover.r, null);

    const frame = shape.getBoundingClientRect();
    const row = hover.r[0];
    const at = row ? toWindow(svg, row[4], row[5]) : { x: frame.left + frame.width / 2, y: frame.top };
    place(at.x, at.y);
}

/** What a shape says, or null when it cannot be read. */
function read(shape) {
    const key = shape.dataset.chartHover;
    try {
        const hover = JSON.parse(key);

        return hover && Array.isArray(hover.r) ? { ...hover, key } : null;
    } catch {
        return null;
    }
}

function show(svg, hover, rows, near) {
    const content = JSON.stringify([hover.key, rows, near]);
    if (shown?.svg === svg && shown.content === content) {
        return;
    }

    close();
    shown = { svg, hover, content };
    if (hover.h) {
        box.append(element('div', 'chart-tooltip__heading', hover.h));
    }
    for (const row of rows) {
        const line = element('div', 'chart-tooltip__row');
        line.classList.toggle('chart-tooltip__row--near', row === near);
        line.append(swatch(row[2], row[3]), element('span', 'chart-tooltip__name', row[0]), element('span', 'chart-tooltip__value', row[1]));
        box.append(line);
    }
    box.hidden = false;
    if (hover.g !== null) {
        drawGuide(svg, hover.g);
    }
}

function close() {
    shown = null;
    guide?.remove();
    guide = null;
    box.hidden = true;
    box.replaceChildren();
}

function drawGuide(svg, x) {
    const [, top, , bottom] = svg.dataset.chartPlot.split(' ');
    guide = document.createElementNS(NS, 'line');
    const attributes = { class: 'chart__guide', x1: x, x2: x, y1: top, y2: bottom, stroke: '#5f6368', 'stroke-width': 1, 'pointer-events': 'none' };
    Object.entries(attributes).forEach(([name, value]) => guide.setAttribute(name, value));
    svg.insertBefore(guide, svg.querySelector(':scope > .chart__line, :scope > .chart__marker, :scope > .chart__hit'));
}

/** Puts the box beside the pointer, on the side that has room, inside the window. */
function place(x, y) {
    const { width, height } = box.getBoundingClientRect();
    const right = x + POINTER_GAP;
    const left = right + width > window.innerWidth - EDGE ? x - POINTER_GAP - width : right;
    box.style.left = `${Math.max(EDGE, left)}px`;
    box.style.top = `${Math.max(EDGE, Math.min(window.innerHeight - height - EDGE, y - height / 2))}px`;
}

function toChart(svg, x, y) {
    const [, , width] = svg.getAttribute('viewBox').split(' ').map(Number);
    const frame = svg.getBoundingClientRect();
    const scale = frame.width / width || 1;

    return { x: (x - frame.left) / scale, y: (y - frame.top) / scale };
}

function toWindow(svg, x, y) {
    const [, , width] = svg.getAttribute('viewBox').split(' ').map(Number);
    const frame = svg.getBoundingClientRect();
    const scale = frame.width / width || 1;

    return { x: frame.left + x * scale, y: frame.top + y * scale };
}

function closeOutside(event) {
    if (shown && !shown.svg.contains(event.target)) {
        close();
    }
}

function closeOnEscape(event) {
    if (event.key === 'Escape' && shown) {
        event.preventDefault();
        close();
    }
}

function element(name, className, text = '') {
    const one = document.createElement(name);
    one.className = className;
    one.textContent = text;

    return one;
}

/** A dot in the series colour. It is SVG so that it uses the same colour classes as the chart. */
function swatch(colour, name) {
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('class', 'chart-tooltip__swatch');
    svg.setAttribute('viewBox', '0 0 10 10');
    svg.setAttribute('aria-hidden', 'true');
    if (colour) {
        const dot = document.createElementNS(NS, 'circle');
        const attributes = { cx: 5, cy: 5, r: 4.5, fill: colour, ...(name ? { class: `chart__fill--${name}` } : {}) };
        Object.entries(attributes).forEach(([key, value]) => dot.setAttribute(key, value));
        svg.append(dot);
    }

    return svg;
}
