<?php
namespace App\Report;

/** Summarises search log rows. Pure logic. Each row: {queryType, queryText, mode, status, latencyMs, createdAt(Y-m-d), via} */
final class ReportBuilder
{
    /** @param array<int, array<string, mixed>> $rows */
    public function summarize(array $rows, int $top = 10): array
    {
        $total = count($rows);
        $modes = ['live' => 0, 'saved' => 0, 'none' => 0];
        $status = ['found' => 0, 'multiple' => 0, 'not_found' => 0];
        $notFound = []; $searched = []; $perDay = []; $lat = []; $via = [];
        foreach ($rows as $r) {
            $modes[$r['mode']] = ($modes[$r['mode']] ?? 0) + 1;
            $status[$r['status']] = ($status[$r['status']] ?? 0) + 1;
            $key = mb_strtolower(trim((string) $r['queryText']));
            if ($key !== '') {
                $searched[$key] = ($searched[$key] ?? 0) + 1;
                if ($r['status'] === 'not_found') { $notFound[$key] = ($notFound[$key] ?? 0) + 1; }
            }
            $perDay[$r['createdAt']] = ($perDay[$r['createdAt']] ?? 0) + 1;
            $lat[] = (int) $r['latencyMs'];
            $v = $r['via'] ?? 'typed'; $via[$v] = ($via[$v] ?? 0) + 1;
        }
        arsort($notFound); arsort($searched); ksort($perDay); sort($lat);
        $p95 = $lat ? $lat[(int) max(0, ceil(0.95 * count($lat)) - 1)] : 0;
        $pct = static fn (int $n) => $total ? round(100 * $n / $total, 1) : 0.0;
        return [
            'totalSearches' => $total,
            'liveRatePct' => $pct($modes['live']),
            'savedFallbackRatePct' => $pct($modes['saved']),    // how often the live source was unavailable
            'notFoundRatePct' => $pct($status['not_found']),
            'byMode' => $modes, 'byStatus' => $status, 'byInput' => $via,
            'avgLatencyMs' => $lat ? (int) round(array_sum($lat) / count($lat)) : 0,
            'p95LatencyMs' => $p95,
            'topNotFound' => $this->top($notFound, $top),
            'topSearched' => $this->top($searched, $top),
            'perDay' => $perDay,
        ];
    }

    private function top(array $counts, int $n): array
    {
        $out = [];
        foreach (array_slice($counts, 0, $n, true) as $k => $c) { $out[] = ['query' => (string) $k, 'count' => $c]; }
        return $out;
    }
}
