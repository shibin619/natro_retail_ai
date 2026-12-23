<?php
namespace App\Lookup;

/** A product as reported by a source. Money is kept as decimal strings; nothing is invented. */
final class ProductData
{
    /** @param string[] $aliases */
    public function __construct(
        public readonly string $barcode,
        public readonly string $name,
        public readonly ?string $mrp,
        public readonly ?string $sellingPrice,
        public readonly ?string $unit = null,
        public readonly ?string $stock = null,          // null = unknown (never shown as zero)
        public readonly ?\DateTimeImmutable $sourceAsOf = null,
        public readonly array $aliases = [],
    ) {
    }

    /** Stable hash of business fields (not timestamps) for change detection and version-checked rollback. */
    public function fingerprint(): string
    {
        $n = static fn (?string $v) => $v === null ? '' : (str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v);
        $a = $this->aliases; sort($a);
        return sha1(json_encode([$this->barcode, $this->name, $n($this->mrp), $n($this->sellingPrice), (string) $this->unit, (string) $this->stock, $a], JSON_UNESCAPED_UNICODE));
    }

    public function toArray(): array
    {
        return [
            'barcode' => $this->barcode,
            'name' => $this->name,
            'aliases' => $this->aliases,
            'mrp' => $this->mrp,
            'sellingPrice' => $this->sellingPrice,
            'unit' => $this->unit,
            'stock' => $this->stock,
            'sourceAsOf' => $this->sourceAsOf?->format(DATE_ATOM),
        ];
    }
}
