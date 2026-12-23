<?php
namespace App\Lookup;

/**
 * Live source first; on failure fall back to the saved copy and say so loudly.
 * Saved data is never labelled live. The service never invents products.
 */
final class LookupService
{
    private const MAX_CANDIDATES = 8;
    private const POOL = 2000;
    private SearchRanker $ranker;

    /** @param callable():\DateTimeImmutable|null $now */
    public function __construct(
        private readonly SnapshotStoreInterface $snapshots,
        private readonly float $barcodeTimeout = 2.0,
        private readonly float $textTimeout = 3.0,
        private readonly float $overallTimeout = 5.0,
        private $now = null,
        ?SearchRanker $ranker = null,
        private readonly ?AliasResolverInterface $aliases = null,
    ) {
        $this->ranker = $ranker ?? new SearchRanker();
    }

    public function lookup(int $tenantId, ?ConnectorInterface $connector, LookupQuery $q): LookupResult
    {
        $start = microtime(true);
        $value = trim($q->value);
        if ($value === '') {
            return $this->result(LookupResult::NOT_FOUND, LookupResult::MODE_NONE, [], null, null, $start);
        }

        // Live attempt: one try, then one retry inside the overall budget.
        if ($connector !== null) {
            $first = $q->type === LookupQuery::BARCODE ? $this->barcodeTimeout : $this->textTimeout;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $remaining = $this->overallTimeout - (microtime(true) - $start);
                if ($remaining <= 0.05) {
                    break;
                }
                $timeout = $attempt === 0 ? min($first, $remaining) : $remaining;
                try {
                    $products = $q->type === LookupQuery::BARCODE
                        ? array_filter([$connector->findByBarcode($value, $timeout)])
                        : $this->withAliasHits($tenantId, $value, $connector->search($value, self::MAX_CANDIDATES, $timeout), $connector, $timeout);
                } catch (SourceUnavailableException) {
                    continue;
                }
                return $this->fromLive($tenantId, $products, $start, $q->type === LookupQuery::TEXT ? $value : null, !$connector instanceof LocalSourceInterface);
            }
        }

        return $this->fromSaved($tenantId, $q, $value, $start);
    }

    /** @param ProductData[] $products */
    private function fromLive(int $tenantId, array $products, float $start, ?string $text, bool $persist): LookupResult
    {
        $now = $this->now();
        $items = [];
        foreach (array_values($products) as $p) {
            if ($persist) { $this->snapshots->save($tenantId, $p, $now); }
            $items[] = ['product' => $p, 'fetchedAt' => $now];
        }
        $items = $text === null ? $items : $this->decide($text, $items);
        $status = $this->statusFor($items, $text !== null);
        return $this->result($status, LookupResult::MODE_LIVE, $items, $items ? $now : null, null, $start);
    }

    private function fromSaved(int $tenantId, LookupQuery $q, string $value, float $start): LookupResult
    {
        $isText = $q->type === LookupQuery::TEXT;
        $rows = $isText
            ? $this->snapshots->all($tenantId, self::POOL)
            : array_filter([$this->snapshots->findByBarcode($tenantId, $value)]);

        $items = [];
        foreach ($rows as [$product, $fetchedAt]) {
            $items[] = ['product' => $product, 'fetchedAt' => $fetchedAt];
        }
        if ($isText && $this->aliases !== null) {
            foreach ($items as $k => $i) {
                if (in_array($i['product']->barcode, $this->aliases->barcodesFor($tenantId, $value), true)) {
                    $p = $i['product'];
                    $items[$k]['product'] = new ProductData($p->barcode, $p->name, $p->mrp, $p->sellingPrice, $p->unit, $p->stock, $p->sourceAsOf, array_merge($p->aliases, [$value]));
                }
            }
        }
        if ($isText) { $items = $this->decide($value, $items); }
        $last = null;
        foreach ($items as $i) {
            if ($i['fetchedAt'] !== null && ($last === null || $i['fetchedAt'] > $last)) { $last = $i['fetchedAt']; }
        }
        $warning = 'Live source unreachable. Showing saved data, which may be outdated.';
        $status = $this->statusFor($items, $isText);
        return $this->result($status, $items ? LookupResult::MODE_SAVED : LookupResult::MODE_NONE, $items, $last, $warning, $start);
    }

    /**
     * Approved aliases point at barcodes. Fetch those products from the source and carry the alias text on them
     * so they rank as an exact match even when the source's own search cannot understand the word.
     * @param ProductData[] $products @return ProductData[]
     */
    private function withAliasHits(int $tenantId, string $text, array $products, ConnectorInterface $connector, float $timeout): array
    {
        if ($this->aliases === null) { return $products; }
        $byBarcode = [];
        foreach ($products as $p) { $byBarcode[$p->barcode] = $p; }
        foreach (array_slice($this->aliases->barcodesFor($tenantId, $text), 0, 5) as $bc) {
            $p = $byBarcode[$bc] ?? $connector->findByBarcode($bc, $timeout);
            if ($p !== null) { $byBarcode[$bc] = new ProductData($p->barcode, $p->name, $p->mrp, $p->sellingPrice, $p->unit, $p->stock, $p->sourceAsOf, array_merge($p->aliases, [$text])); }
        }
        return array_values($byBarcode);
    }

    /** Rank text matches; if one is clearly best keep only it, otherwise keep the shortlist for the user to choose. */
    private function decide(string $text, array $items): array
    {
        $ranked = $this->ranker->rank($text, $items, self::MAX_CANDIDATES);
        $this->autoSelected = $ranked !== [] && $this->ranker->canAutoSelect($ranked);
        if ($this->autoSelected) {
            $ranked = [$ranked[0]];
        }
        return array_map(static fn (array $r) => ['product' => $r['product'], 'fetchedAt' => $r['fetchedAt']], $ranked);
    }

    private function statusFor(array $items, bool $isText): string
    {
        if (count($items) === 0) { return LookupResult::NOT_FOUND; }
        if (count($items) === 1 && (!$isText || $this->autoSelected)) { return LookupResult::FOUND; }
        return LookupResult::MULTIPLE;
    }

    private bool $autoSelected = false;

    private function result(string $status, string $mode, array $items, ?\DateTimeImmutable $last, ?string $warning, float $start): LookupResult
    {
        return new LookupResult($status, $mode, $items, $last, $warning, (int) round((microtime(true) - $start) * 1000));
    }

    private function now(): \DateTimeImmutable
    {
        return $this->now ? ($this->now)() : new \DateTimeImmutable();
    }
}
