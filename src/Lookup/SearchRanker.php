<?php
namespace App\Lookup;

/**
 * Ranks candidates for a typed or spoken query: exact > prefix > substring > fuzzy.
 * Never invents anything: it only orders and filters products it was given.
 */
final class SearchRanker
{
    public function __construct(
        private readonly float $minScore = 0.72,
        private readonly float $autoSelectScore = 0.90,
        private readonly float $autoSelectMargin = 0.15,
    ) {}

    /**
     * @param array<int, array{product: ProductData, fetchedAt: ?\DateTimeImmutable}> $items
     * @return array<int, array{product: ProductData, fetchedAt: ?\DateTimeImmutable, score: float}> best first
     */
    public function rank(string $query, array $items, int $limit = 8): array
    {
        $qn = TextNormalizer::normalize($query);
        $qt = TextNormalizer::tokens($query);
        if ($qn === '' || !$qt) { return []; }

        $out = [];
        foreach ($items as $item) {
            $best = 0.0;
            foreach (array_merge([$item['product']->name], $item['product']->aliases) as $label) {
                $best = max($best, $this->scoreLabel($qn, $qt, $label));
            }
            if ($best >= $this->minScore) { $out[] = $item + ['score' => $best]; }
        }
        usort($out, static fn ($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['product']->name, $b['product']->name));
        return array_slice($out, 0, $limit);
    }

    /** True only when the top result is clearly ahead; otherwise the user must choose. */
    public function canAutoSelect(array $ranked): bool
    {
        if (count($ranked) === 1) { return $ranked[0]['score'] >= $this->autoSelectScore; }
        return count($ranked) > 1
            && $ranked[0]['score'] >= $this->autoSelectScore
            && ($ranked[0]['score'] - $ranked[1]['score']) >= $this->autoSelectMargin;
    }

    private function scoreLabel(string $qn, array $qt, string $label): float
    {
        $ln = TextNormalizer::normalize($label);
        if ($ln === '') { return 0.0; }
        if ($ln === $qn) { return 1.0; }
        if (str_starts_with($ln, $qn)) { return 0.93; }
        if (str_contains($ln, $qn)) { return 0.85; }

        // Token by token: each query word must match some word of the label (typos allowed).
        $lt = TextNormalizer::tokens($label);
        $sum = 0.0;
        foreach ($qt as $q) {
            $tokBest = 0.0;
            foreach ($lt as $t) {
                $s = str_starts_with($t, $q) ? 0.92 : Similarity::score($q, $t);
                $tokBest = max($tokBest, $s);
            }
            $sum += $tokBest;
        }
        $avg = $sum / count($qt);
        return min(0.89, $avg * 0.95);   // fuzzy never outranks an exact/prefix/substring hit
    }
}
