/**
 * Build the cumulative end-point timeline for a variant from its shipping batches.
 * Returns sorted endpoints and the actual reported ranges for each date.
 */
export function buildTimeline(batches) {
    const map = new Map();
    for (const b of batches) {
        const date = b.ship_date;
        const end = Number(b.order_range_end);
        if (!date || Number.isNaN(end)) {
            continue;
        }
        const point = map.get(date) ?? { date, end, ranges: [] };
        point.end = Math.max(point.end, end);
        const start = Number(b.order_range_start);
        if (b.order_range_start != null && Number.isInteger(start) && start > 0 && start <= end) {
            point.ranges.push({ date, start, end });
        }
        map.set(date, point);
    }

    const points = Array.from(map.values());
    points.sort((a, b) => a.end - b.end || String(a.date).localeCompare(String(b.date)));

    // Deduplicate: if two points have the same end, keep the earlier date
    const deduped = [];
    for (const p of points) {
        if (deduped.length === 0 || p.end > deduped[deduped.length - 1].end) {
            deduped.push(p);
        } else {
            deduped[deduped.length - 1].ranges.push(...p.ranges);
        }
    }

    return deduped;
}

function toTimestamp(dateStr) {
    if (!dateStr) return NaN;

    if (dateStr instanceof Date) {
        if (Number.isNaN(dateStr.getTime())) return NaN;
        return Date.UTC(dateStr.getUTCFullYear(), dateStr.getUTCMonth(), dateStr.getUTCDate());
    }

    if (typeof dateStr === 'string') {
        const match = dateStr.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (match) {
            const year = Number(match[1]);
            const month = Number(match[2]) - 1;
            const day = Number(match[3]);
            return Date.UTC(year, month, day);
        }
    }

    const parsed = new Date(dateStr);
    if (Number.isNaN(parsed.getTime())) return NaN;

    return Date.UTC(parsed.getUTCFullYear(), parsed.getUTCMonth(), parsed.getUTCDate());
}

function formatDate(ts) {
    if (!Number.isFinite(ts)) {
        return null;
    }

    const d = new Date(ts);
    if (Number.isNaN(d.getTime())) {
        return null;
    }

    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    return `${days[d.getUTCDay()]}, ${months[d.getUTCMonth()]} ${d.getUTCDate()}, ${d.getUTCFullYear()}`;
}

/**
 * Estimate ship date for a given order prefix using the timeline data points.
 * @param {Array<{date: string, end: number}>} timeline - per-model timeline, sorted by end ascending
 * @param {number} orderPrefix - 4-digit order prefix
 * @param {Date} now - comparison clock (UTC calendar day)
 * @returns {{ type: 'shipped'|'estimated'|'extrapolated'|'expired', date?: string, latestReportedDate?: string, formatted: string } | null}
 */
export function estimateShipDate(timeline, orderPrefix, now = new Date()) {
    if (!timeline || timeline.length === 0) return null;

    // A reported batch covering this prefix takes precedence over interpolation.
    // Prefix coverage is not confirmation of the customer's individual shipment.
    const matched = timeline.flatMap((p) => p.ranges ?? [])
        .filter((r) => orderPrefix >= r.start && orderPrefix <= r.end)
        .sort((a, b) => toTimestamp(a.date) - toTimestamp(b.date))[0];
    if (matched) {
        const formatted = formatDate(toTimestamp(matched.date));
        if (formatted) return { type: 'shipped', date: matched.date, formatted };
    }

    // Already shipped
    if (orderPrefix <= timeline[0].end) {
        const ts = toTimestamp(timeline[0].date);
        const formatted = formatDate(ts);
        if (!formatted) return null;

        return {
            type: 'shipped',
            date: timeline[0].date,
            formatted,
        };
    }

    // Interpolate within known range
    for (let i = 1; i < timeline.length; i++) {
        if (orderPrefix <= timeline[i].end) {
            const prevEnd = timeline[i - 1].end;
            const currEnd = timeline[i].end;
            const prevTs = toTimestamp(timeline[i - 1].date);
            const currTs = toTimestamp(timeline[i].date);

            if (currEnd === prevEnd) {
                const formatted = formatDate(currTs);
                if (!formatted) return null;

                return {
                    type: 'shipped',
                    date: timeline[i].date,
                    formatted,
                };
            }

            const ratio = (orderPrefix - prevEnd) / (currEnd - prevEnd);
            const estimatedTs = prevTs + ratio * (currTs - prevTs);
            const formatted = formatDate(estimatedTs);
            if (!formatted) return null;
            return { type: 'estimated', formatted };
        }
    }

    // Extrapolate beyond known data using the model's overall shipping rate.
    // Using the full history (first to last point) gives a stable, model-specific
    // rate that isn't skewed by small cleanup batches.
    if (timeline.length >= 2) {
        const first = timeline[0];
        const last = timeline[timeline.length - 1];
        const lastTs = toTimestamp(last.date);
        const firstTs = toTimestamp(first.date);

        const totalOrders = last.end - first.end;
        const totalTime = lastTs - firstTs;

        if (totalOrders <= 0 || totalTime <= 0) return null;

        const overallRate = totalTime / totalOrders; // ms per order number

        const extra = (orderPrefix - last.end) * overallRate;
        const projectedTs = lastTs + extra;
        const formatted = formatDate(projectedTs);
        if (!formatted) return null;

        // A projection strictly before today (UTC) is no longer actionable.
        // Keep the latest actual report separate from the missing projected date.
        if (projectedTs < toTimestamp(now)) {
            const latestReportedTs = Math.max(...timeline
                .flatMap((point) => [point.date, ...(point.ranges ?? []).map((range) => range.date)])
                .map(toTimestamp)
                .filter(Number.isFinite));
            return {
                type: 'expired',
                latestReportedDate: new Date(latestReportedTs).toISOString().slice(0, 10),
                formatted: formatDate(latestReportedTs),
            };
        }
        return { type: 'extrapolated', formatted };
    }

    return null;
}
