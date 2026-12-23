<?php
namespace App\Lookup;

final class LookupResult
{
    public const FOUND = 'found';
    public const MULTIPLE = 'multiple';      // user must choose; never auto-pick
    public const NOT_FOUND = 'not_found';

    public const MODE_LIVE = 'live';
    public const MODE_SAVED = 'saved';       // fallback: possibly outdated
    public const MODE_NONE = 'none';

    /** @param array<int, array{product: ProductData, fetchedAt: ?\DateTimeImmutable}> $items */
    public function __construct(
        public readonly string $status,
        public readonly string $mode,
        public readonly array $items,
        public readonly ?\DateTimeImmutable $lastFetchedAt,
        public readonly ?string $warning,
        public readonly int $latencyMs,
    ) {
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'mode' => $this->mode,
            'outdated' => $this->mode === self::MODE_SAVED,
            'warning' => $this->warning,
            'lastFetchedAt' => $this->lastFetchedAt?->format(DATE_ATOM),
            'latencyMs' => $this->latencyMs,
            'items' => array_map(static fn (array $i) => $i['product']->toArray() + [
                'fetchedAt' => $i['fetchedAt']?->format(DATE_ATOM),
            ], $this->items),
        ];
    }
}
