import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildTimeline, estimateShipDate } from '../../resources/js/lib/estimation.js';

test('reported Clear Purple Max 512 GB batch takes priority over interpolation', () => {
    const timeline = buildTimeline([
        { ship_date: '2026-12-03', order_range_start: 3198, order_range_end: 3284 },
        { ship_date: '2026-12-04', order_range_start: 3284, order_range_end: 3417 },
    ]);
    assert.deepEqual(estimateShipDate(timeline, 3400), {
        type: 'shipped', date: '2026-12-04', formatted: 'Fri, Dec 4, 2026',
    });
    assert.equal(estimateShipDate(timeline, 3418).type, 'extrapolated');
});

test('same-day disjoint ranges retain gaps and duplicate endpoints retain actual range dates', () => {
    const timeline = buildTimeline([
        { ship_date: '2026-12-02', order_range_start: 1000, order_range_end: 1100 },
        { ship_date: '2026-12-04', order_range_start: 1200, order_range_end: 1300 },
        { ship_date: '2026-12-04', order_range_start: 1400, order_range_end: 1500 },
        { ship_date: '2026-12-05', order_range_start: 1350, order_range_end: 1500 },
    ]);
    assert.equal(estimateShipDate(timeline, 1250).date, '2026-12-04');
    assert.equal(estimateShipDate(timeline, 1355).date, '2026-12-05');
    assert.equal(estimateShipDate(timeline, 1150).type, 'estimated');
    assert.equal(estimateShipDate([], 3400), null);
});
