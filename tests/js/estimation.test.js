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
    assert.equal(estimateShipDate(timeline, 3418, new Date('2026-12-04T12:00:00Z')).type, 'extrapolated');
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


test('expired unreported projections show the latest model batch, not a projected date', () => {
    const timeline = buildTimeline([
        { ship_date: '2026-10-08', order_range_start: 2700, order_range_end: 2876 },
        { ship_date: '2026-10-19', order_range_start: 2876, order_range_end: 2940 },
        { ship_date: '2026-10-30', order_range_start: 2940, order_range_end: 3023 },
        { ship_date: '2026-11-11', order_range_start: 3023, order_range_end: 3157 },
        { ship_date: '2026-11-23', order_range_start: 3157, order_range_end: 3198 },
        { ship_date: '2026-12-03', order_range_start: 3198, order_range_end: 3284 },
        { ship_date: '2026-12-04T00:00:00.000000Z', order_range_start: 3284, order_range_end: 3417 },
    ]);
    const now = new Date('2027-01-01T22:00:00Z');
    const expected = { type: 'expired', latestReportedDate: '2026-12-04', formatted: 'Fri, Dec 4, 2026' };
    assert.deepEqual(estimateShipDate(timeline, 3420, now), expected);
    assert.deepEqual(estimateShipDate(timeline, 3500, now), expected);
    assert.equal(estimateShipDate(timeline, 3400, now).type, 'shipped');
    assert.deepEqual(estimateShipDate(timeline, 4000, now), { type: 'extrapolated', formatted: 'Wed, Feb 3, 2027' });
    const dec4 = { type: 'extrapolated', formatted: 'Fri, Dec 4, 2026' };
    assert.deepEqual(estimateShipDate(timeline, 3420, new Date('2026-12-03T23:59:59Z')), dec4);
    assert.deepEqual(estimateShipDate(timeline, 3420, new Date('2026-12-04T23:59:59Z')), dec4);
    assert.deepEqual(estimateShipDate(timeline, 3420, new Date('2026-12-05T00:00:00Z')), expected);
});

test('expired result uses the latest actual report even when a cleanup batch has a lower endpoint', () => {
    const timeline = buildTimeline([
        { ship_date: '2026-12-01', order_range_start: 1000, order_range_end: 1100 },
        { ship_date: '2026-12-02', order_range_start: 1100, order_range_end: 1200 },
        { ship_date: '2026-12-03', order_range_start: 1150, order_range_end: 1200 },
    ]);
    assert.deepEqual(estimateShipDate(timeline, 1201, new Date('2027-01-01T12:00:00Z')), {
        type: 'expired', latestReportedDate: '2026-12-03', formatted: 'Thu, Dec 3, 2026',
    });
});
