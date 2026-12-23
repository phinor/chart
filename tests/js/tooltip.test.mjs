import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { installChartTooltips } from '../../assets/chart-tooltip.js';

const escape = text => text.replaceAll('&', '&amp;').replaceAll('"', '&quot;').replaceAll('<', '&lt;');
const hit = (heading, guide, rows, title = heading) =>
    `<rect class="chart__hit" width="50" height="100" data-chart-hover="${escape(JSON.stringify({ h: heading, g: guide, r: rows }))}"><title>${escape(title)}</title></rect>`;
const svg = (mode, content) =>
    `<svg xmlns="http://www.w3.org/2000/svg" class="chart" viewBox="0 0 100 100" data-chart-tooltip="${mode}" data-chart-plot="0 10 100 90">${content}</svg>`;

const TERM_1 = hit('Term 1', 25, [['Science', '80%', '#257de0', 'series-1', 25, 20], ['<img src=x>', '40%', '#f47230', 'series-2', 25, 60]]);
const TERM_2 = hit('Term 2', 75, [['Science', '70%', '#257de0', 'series-1', 75, 30]]);
const BAR = hit('Test 1', null, [['Mark', '58%', '#257de0', 'series-1', 50, 42], ['Share', '7.5%', '', null, 50, 42]]);

let remove;
const add = html => {
    const holder = document.createElement('div');
    holder.innerHTML = html;
    document.body.append(holder);
    holder.querySelectorAll('svg').forEach(one => {
        one.getBoundingClientRect = () => ({ left: 0, top: 0, width: 200, height: 200, right: 200, bottom: 200 });
    });
    return holder;
};
const point = (target, type, x = 50, y = 40, pointerType = 'mouse') => {
    const event = new MouseEvent(type, { bubbles: type !== 'pointerleave', clientX: x, clientY: y });
    Object.defineProperty(event, 'pointerType', { value: pointerType });
    target.dispatchEvent(event);
};
const key = (target, name) => {
    const event = new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
    target.dispatchEvent(event);
    return event;
};
const box = () => document.querySelector('.chart-tooltip');
const rows = () => [...box().querySelectorAll('.chart-tooltip__row')].map(row => row.textContent);
const near = () => [...box().querySelectorAll('.chart-tooltip__row--near')].map(row => row.textContent);
const heading = () => box().querySelector('.chart-tooltip__heading').textContent;

beforeEach(() => { document.body.replaceChildren(); });
afterEach(() => { remove?.(); remove = undefined; delete document.elementsFromPoint; });

describe('chart tooltips', () => {
    it('shows every row and marks the nearest in whole mode', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove', 50, 110);

        expect(box().hidden).toBe(false);
        expect(heading()).toBe('Term 1');
        expect(rows()).toEqual(['Science80%', '<img src=x>40%']);
        expect(near()).toEqual(['<img src=x>40%']);
        expect(chart.querySelector('.chart__guide').getAttribute('x1')).toBe('25');
        expect(chart.querySelector('.chart__guide').getAttribute('y2')).toBe('90');
    });

    it('shows one row in nearest mode', () => {
        const chart = add(svg('nearest', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove', 50, 42);

        expect(rows()).toEqual(['Science80%']);
    });

    it('prefers the bar that the pointer is over to a nearer top', () => {
        const chart = add(svg('nearest', hit('T', 50, [['A', '90', '', null, 40, 10], ['B', '10', '', null, 60, 90]])));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove', 84, 170);

        expect(rows()).toEqual(['A90']);
    });

    it('shows every row of a bar in nearest mode', () => {
        const chart = add(svg('nearest', BAR));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');

        expect(rows()).toEqual(['Mark58%', 'Share7.5%']);
        expect(near()).toEqual([]);
        expect(chart.querySelector('.chart__guide')).toBeNull();
        expect(box().querySelectorAll('circle').length).toBe(1);
        expect(box().querySelector('circle').getAttribute('class')).toBe('chart__fill--series-1');
        expect(box().querySelector('circle').getAttribute('fill')).toBe('#257de0');
    });

    it('chooses the nearest of points that lie over each other', () => {
        const chart = add(svg('nearest', hit('Far', null, [['x', '1', '', null, 30, 30]]) + hit('Close', null, [['x', '2', '', null, 26, 21]])));
        const [far, close] = chart.querySelectorAll('rect');
        document.elementsFromPoint = () => [far, close, chart];
        remove = installChartTooltips();
        point(far, 'pointermove', 50, 40);

        expect(heading()).toBe('Close');
    });

    it('removes titles on install and restores them on removal', () => {
        const chart = add(svg('whole', hit('Term 1', 25, [], 'Term 1\nScience: 80%')));
        const before = chart.innerHTML;
        remove = installChartTooltips();

        expect(chart.querySelector('title')).toBeNull();
        expect(chart.querySelector('rect').getAttribute('aria-label')).toBe('Term 1\nScience: 80%');
        expect(chart.querySelector('svg').getAttribute('tabindex')).toBe('0');

        remove();
        expect(chart.innerHTML).toBe(before);
        expect(box()).toBeNull();
        point(chart.querySelector('rect'), 'pointermove');
        expect(box()).toBeNull();
    });

    it('does not double its listeners or its box when installed twice', () => {
        const chart = add(svg('whole', TERM_1 + TERM_2));
        const first = installChartTooltips();
        remove = installChartTooltips();
        const image = chart.querySelector('svg');
        key(image, 'ArrowRight');

        expect(document.querySelectorAll('.chart-tooltip').length).toBe(1);
        expect(heading()).toBe('Term 1');
        first();
    });

    it('starts a chart added after the first install', () => {
        add(svg('whole', TERM_1));
        installChartTooltips();
        const chart = add(svg('whole', TERM_2));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');

        expect(heading()).toBe('Term 2');
    });

    it('forgets charts that left the page', () => {
        const chart = add(svg('whole', TERM_1));
        installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');
        chart.remove();
        remove = installChartTooltips();

        expect(box().hidden).toBe(true);
    });

    it('writes names as text', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');

        expect(box().querySelector('img')).toBeNull();
        expect(rows()[1]).toContain('<img src=x>');
    });

    it('opens on a tap and closes on a tap elsewhere', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointerdown', 50, 40, 'touch');
        point(chart.querySelector('svg'), 'pointerleave', 50, 40, 'touch');
        expect(box().hidden).toBe(false);

        point(document.body, 'pointerdown', 500, 500, 'touch');
        expect(box().hidden).toBe(true);
        expect(chart.querySelector('.chart__guide')).toBeNull();
    });

    it('stays open when the tap takes the focus from another chart', () => {
        const chart = add(svg('whole', TERM_1) + svg('whole', TERM_2));
        const [first, second] = chart.querySelectorAll('svg');
        remove = installChartTooltips();
        first.focus();
        point(second.querySelector('rect'), 'pointerdown', 50, 40, 'touch');
        second.focus();
        expect(heading()).toBe('Term 2');

        second.blur();
        expect(box().hidden).toBe(true);
    });

    it('closes when the mouse leaves the chart', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');
        point(chart.querySelector('svg'), 'pointerleave');

        expect(box().hidden).toBe(true);
    });

    it('moves with the arrow keys and closes with Escape', () => {
        const chart = add(svg('nearest', TERM_1 + TERM_2 + TERM_2));
        const image = chart.querySelector('svg');
        remove = installChartTooltips();

        expect(key(image, 'ArrowRight').defaultPrevented).toBe(true);
        expect(heading()).toBe('Term 1');
        expect(rows()).toHaveLength(2);
        key(image, 'ArrowRight');
        expect(heading()).toBe('Term 2');
        key(image, 'ArrowRight');
        key(image, 'ArrowLeft');
        expect(heading()).toBe('Term 1');
        expect(key(image, 'Escape').defaultPrevented).toBe(true);
        expect(box().hidden).toBe(true);
        expect(key(image, 'Escape').defaultPrevented).toBe(false);
        expect(key(image, 'Tab').defaultPrevented).toBe(false);
    });

    it('closes with Escape while the mouse is over the chart', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointermove');
        key(document.body, 'Escape');

        expect(box().hidden).toBe(true);
    });

    it.each([['pointercancel', 'svg'], ['scroll', 'document']])('closes on %s', (type, target) => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        point(chart.querySelector('rect'), 'pointerdown', 50, 40, 'touch');
        (target === 'svg' ? chart.querySelector('svg') : document).dispatchEvent(new Event(type));

        expect(box().hidden).toBe(true);
    });

    it.each(['altKey', 'ctrlKey', 'metaKey', 'shiftKey'])('leaves the arrow keys with %s to the browser', modifier => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        const event = new KeyboardEvent('keydown', { key: 'ArrowRight', [modifier]: true, bubbles: true, cancelable: true });
        chart.querySelector('svg').dispatchEvent(event);

        expect(event.defaultPrevented).toBe(false);
        expect(box().hidden).toBe(true);
    });

    it('ignores a shape whose data is not valid JSON', () => {
        const chart = add(svg('whole', '<rect data-chart-hover="{oops"/><rect data-chart-hover="null"/>'));
        remove = installChartTooltips();
        const errors = vi.fn();
        window.addEventListener('error', errors);
        chart.querySelectorAll('rect').forEach(shape => point(shape, 'pointermove'));
        key(chart.querySelector('svg'), 'ArrowRight');
        window.removeEventListener('error', errors);

        expect(errors).not.toHaveBeenCalled();
        expect(box().hidden).toBe(true);
    });

    it('keeps the box inside the window', () => {
        const chart = add(svg('whole', TERM_1));
        remove = installChartTooltips();
        box().getBoundingClientRect = () => ({ width: 300, height: 100 });
        point(chart.querySelector('rect'), 'pointermove', window.innerWidth - 10, 5);

        expect(parseFloat(box().style.left)).toBe(window.innerWidth - 10 - 16 - 300);
        expect(parseFloat(box().style.top)).toBe(6);
    });
});
