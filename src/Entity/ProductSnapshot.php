<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Last known product data per tenant. Used only as a clearly labelled fallback. */
#[ORM\Entity]
#[ORM\Table(name: 'product_snapshot')]
#[ORM\UniqueConstraint(name: 'uniq_snapshot_tenant_barcode', columns: ['tenant_id', 'barcode'])]
class ProductSnapshot
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    /** Text, never numeric: leading zeros are significant. */
    #[ORM\Column(length: 64)]
    private string $barcode;
    #[ORM\Column(length: 255)]
    private string $name;
    #[ORM\Column(type: 'json')]
    private array $aliases = [];
    #[ORM\Column(type: 'decimal', precision: 14, scale: 4, nullable: true)]
    private ?string $mrp = null;
    #[ORM\Column(type: 'decimal', precision: 14, scale: 4, nullable: true)]
    private ?string $sellingPrice = null;
    #[ORM\Column(length: 24, nullable: true)]
    private ?string $unit = null;
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $stock = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sourceAsOf = null;
    /** Lower-cased name + aliases, stored as real UTF-8 (JSON column escapes Tamil/Malayalam). */
    #[ORM\Column(type: 'text')]
    private string $searchText = '';
    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function __construct(int $tenantId, string $barcode) { $this->tenantId = $tenantId; $this->barcode = $barcode; $this->fetchedAt = new \DateTimeImmutable(); }
    public function getBarcode(): string { return $this->barcode; }
    public function getName(): string { return $this->name; }
    public function getAliases(): array { return $this->aliases; }
    public function getMrp(): ?string { return $this->mrp; }
    public function getSellingPrice(): ?string { return $this->sellingPrice; }
    public function getUnit(): ?string { return $this->unit; }
    public function getStock(): ?string { return $this->stock; }
    public function getSourceAsOf(): ?\DateTimeImmutable { return $this->sourceAsOf; }
    public function getFetchedAt(): \DateTimeImmutable { return $this->fetchedAt; }
    public function apply(\App\Lookup\ProductData $p, \DateTimeImmutable $fetchedAt): void
    {
        $this->name = $p->name; $this->aliases = $p->aliases; $this->mrp = $p->mrp;
        $this->sellingPrice = $p->sellingPrice; $this->unit = $p->unit; $this->stock = $p->stock;
        $this->sourceAsOf = $p->sourceAsOf; $this->fetchedAt = $fetchedAt;
        $this->searchText = mb_strtolower($p->name.' '.implode(' ', $p->aliases));
    }
}
