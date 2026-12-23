<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** A suggested alternative name for a product. Used in search only after a manager approves it. */
#[ORM\Entity]
#[ORM\Table(name: 'alias_suggestion')]
#[ORM\Index(name: 'idx_alias_lookup', columns: ['tenant_id', 'alias_norm', 'status'])]
class AliasSuggestion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(length: 64)]
    private string $barcode;
    #[ORM\Column(length: 160)]
    private string $alias;
    #[ORM\Column(length: 160)]
    private string $aliasNorm;
    #[ORM\Column(length: 8, nullable: true)]
    private ?string $language;
    /** staff | ai | manager. An AI suggestion is never trusted until approved. */
    #[ORM\Column(length: 12)]
    private string $origin;
    #[ORM\Column(length: 12)]
    private string $status = 'pending';
    #[ORM\Column]
    private int $createdBy;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $tenantId, string $barcode, string $alias, string $aliasNorm, ?string $language, string $origin, int $createdBy)
    {
        $this->tenantId = $tenantId; $this->barcode = $barcode; $this->alias = $alias; $this->aliasNorm = $aliasNorm;
        $this->language = $language; $this->origin = $origin; $this->createdBy = $createdBy; $this->createdAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getBarcode(): string { return $this->barcode; }
    public function getAlias(): string { return $this->alias; }
    public function setStatus(string $s): void { $this->status = $s; }
    public function toArray(): array
    { return ['id' => $this->id, 'barcode' => $this->barcode, 'alias' => $this->alias, 'language' => $this->language, 'origin' => $this->origin, 'status' => $this->status]; }
}
