<?php

namespace App\Services;

use App\Models\ShippingBatch;
use Carbon\Carbon;

class EstimationService
{
    /**
     * Estimate ship date for a given model variant and 4-digit order prefix.
     *
     * @return array{type: string, date?: string, latestReportedDate?: string, formatted: string}|null
     */
    public function estimate(int $modelVariantId, int $orderPrefix): ?array
    {
        return $this->estimateFromTimeline($this->buildTimeline($modelVariantId), $orderPrefix);
    }

    /**
     * @param  array<int, array{date: string, end: int, ranges?: array<int, array{date: string, start: int, end: int}>}>  $timeline
     * @return array{type: string, date?: string, latestReportedDate?: string, formatted: string}|null
     */
    public function estimateFromTimeline(array $timeline, int $orderPrefix): ?array
    {

        if (empty($timeline)) {
            return null;
        }

        // Match actual reported batches before interpolating between endpoints.
        // An order prefix is evidence of batch coverage, not an individual dispatch.
        $matchedDate = null;
        foreach ($timeline as $point) {
            foreach ($point['ranges'] ?? [] as $range) {
                if ($orderPrefix >= $range['start'] && $orderPrefix <= $range['end']
                    && ($matchedDate === null || $range['date'] < $matchedDate)) {
                    $matchedDate = $range['date'];
                }
            }
        }

        if ($matchedDate !== null) {
            return [
                'type' => 'shipped',
                'date' => $matchedDate,
                'formatted' => $this->formatDate($this->toTimestamp($matchedDate)),
            ];
        }

        // Already shipped
        if ($orderPrefix <= $timeline[0]['end']) {
            return [
                'type' => 'shipped',
                'date' => $timeline[0]['date'],
                'formatted' => $this->formatDate($this->toTimestamp($timeline[0]['date'])),
            ];
        }

        // Interpolate within known range
        for ($i = 1; $i < count($timeline); $i++) {
            if ($orderPrefix <= $timeline[$i]['end']) {
                $prevEnd = $timeline[$i - 1]['end'];
                $currEnd = $timeline[$i]['end'];
                $prevTs = $this->toTimestamp($timeline[$i - 1]['date']);
                $currTs = $this->toTimestamp($timeline[$i]['date']);

                if ($currEnd === $prevEnd) {
                    return [
                        'type' => 'shipped',
                        'date' => $timeline[$i]['date'],
                        'formatted' => $this->formatDate($currTs),
                    ];
                }

                $ratio = ($orderPrefix - $prevEnd) / ($currEnd - $prevEnd);
                $estimatedTs = $prevTs + $ratio * ($currTs - $prevTs);

                return [
                    'type' => 'estimated',
                    'formatted' => $this->formatDate($estimatedTs),
                ];
            }
        }

        // Extrapolate beyond known data using the model's overall shipping rate.
        // Using the full history (first to last point) gives a stable, model-specific
        // rate that isn't skewed by small cleanup batches.
        if (count($timeline) >= 2) {
            $first = $timeline[0];
            $last = $timeline[count($timeline) - 1];
            $lastTs = $this->toTimestamp($last['date']);
            $firstTs = $this->toTimestamp($first['date']);

            $totalOrders = $last['end'] - $first['end'];
            $totalTime = $lastTs - $firstTs;

            if ($totalOrders <= 0 || $totalTime <= 0) {
                return null;
            }

            $overallRate = $totalTime / $totalOrders; // ms per order number

            $extra = ($orderPrefix - $last['end']) * $overallRate;

            $projectedTs = $lastTs + $extra;

            // Match the JS UTC calendar-day rule. Do not treat the date of the
            // latest reported batch as an estimate for this unreported prefix.
            if ($projectedTs < Carbon::today('UTC')->getTimestampMs()) {
                $latestReportedDate = $last['date'];
                foreach ($timeline as $point) {
                    $latestReportedDate = max($latestReportedDate, $point['date']);
                    foreach ($point['ranges'] ?? [] as $range) {
                        $latestReportedDate = max($latestReportedDate, $range['date']);
                    }
                }

                return [
                    'type' => 'expired',
                    'latestReportedDate' => $latestReportedDate,
                    'formatted' => $this->formatDate($this->toTimestamp($latestReportedDate)),
                ];
            }

            return [
                'type' => 'extrapolated',
                'formatted' => $this->formatDate($projectedTs),
            ];
        }

        return null;
    }

    /**
     * Build deduplicated timeline sorted by cumulative end points.
     * Matches the JS buildTimeline() function.
     *
     * @return array<int, array{date: string, end: int, ranges?: array<int, array{date: string, start: int, end: int}>}>
     */
    public function buildTimeline(int $modelVariantId): array
    {
        $batches = ShippingBatch::where('model_variant_id', $modelVariantId)
            ->orderBy('order_range_end')
            ->get();

        return $this->buildTimelineFromBatches($batches);
    }

    /**
     * @return array<int, array{date: string, end: int, ranges?: array<int, array{date: string, start: int, end: int}>}>
     */
    private function buildTimelineFromBatches($batches): array
    {
        // Group by date, keeping the maximum endpoint and each actual range.
        $map = [];
        foreach ($batches as $batch) {
            $date = $batch->ship_date->format('Y-m-d');
            $end = (int) $batch->order_range_end;
            $start = (int) $batch->order_range_start;
            $map[$date] ??= ['date' => $date, 'end' => $end, 'ranges' => []];
            $map[$date]['end'] = max($map[$date]['end'], $end);
            if ($start > 0 && $start <= $end) {
                $map[$date]['ranges'][] = ['date' => $date, 'start' => $start, 'end' => $end];
            }
        }

        $points = array_values($map);
        usort($points, fn ($a, $b) => ($a['end'] <=> $b['end']) ?: strcmp($a['date'], $b['date']));

        // Keep all actual ranges, including those from deduplicated endpoints.
        $deduped = [];
        foreach ($points as $p) {
            if (empty($deduped) || $p['end'] > $deduped[count($deduped) - 1]['end']) {
                $deduped[] = $p;
            } else {
                $last = count($deduped) - 1;
                array_push($deduped[$last]['ranges'], ...$p['ranges']);
            }
        }

        return $deduped;
    }

    /**
     * Get estimated date as a Carbon instance (for comparison in notify command).
     */
    public function estimateDate(int $modelVariantId, int $orderPrefix): ?Carbon
    {
        $result = $this->estimate($modelVariantId, $orderPrefix);

        return $this->dateFromResult($result);
    }

    /**
     * @param  array<int, array{date: string, end: int, ranges?: array<int, array{date: string, start: int, end: int}>}>  $timeline
     */
    public function estimateDateFromTimeline(array $timeline, int $orderPrefix): ?Carbon
    {
        return $this->dateFromResult($this->estimateFromTimeline($timeline, $orderPrefix));
    }

    /**
     * @param  array{type: string, date?: string, latestReportedDate?: string, formatted: string}|null  $result
     */
    private function dateFromResult(?array $result): ?Carbon
    {

        if (! $result || $result['type'] === 'expired') {
            return null;
        }

        $dateStr = $result['date'] ?? $this->parseDateFromFormatted($result['formatted']);

        return Carbon::parse($dateStr);
    }

    /**
     * Convert YYYY-MM-DD to millisecond timestamp (matching JS Date.getTime()).
     */
    private function toTimestamp(string $date): float
    {
        return Carbon::parse($date.'T00:00:00Z')->getTimestampMs();
    }

    /**
     * Format a millisecond timestamp to match JS output: "Wed, Jan 15, 2026"
     */
    private function formatDate(float $ms): string
    {
        $carbon = Carbon::createFromTimestampMs($ms, 'UTC');

        $days = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        return sprintf(
            '%s, %s %d, %d',
            $days[$carbon->dayOfWeek],
            $months[$carbon->month - 1],
            $carbon->day,
            $carbon->year,
        );
    }

    /**
     * Format a Carbon date for use in notification emails.
     */
    public function formatDateForEmail(Carbon $date): string
    {
        return $this->formatDate($date->getTimestampMs());
    }

    /**
     * Parse "Wed, Jan 15, 2026" back to "2026-01-15".
     */
    private function parseDateFromFormatted(string $formatted): string
    {
        // Remove day name prefix
        $dateStr = preg_replace('/^\w+,\s*/', '', $formatted);

        return Carbon::parse($dateStr)->format('Y-m-d');
    }
}
