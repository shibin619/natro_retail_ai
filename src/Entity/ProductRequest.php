<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** A request to add/fix a product. Stored here only; nothing is written to the source system. */
#[ORM\Entity]
#[ORM\Table(name: 'product_request')]
#[ORM\Index(name: 'idx_request_tenant_status', columns: ['tenant_id', 'status'])]
class ProductRequest
{
    public const STATUSES = ['open', 'done', 'rejected'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(nullable: true)]
    private ?int $branchId;
    #[ORM\Column]
    private int $requestedBy;
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $barcode;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $name;
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note;
    #[ORM\Column(length: 16)]
    private string $status = 'open';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $tenantId, ?int $branchId, int $requestedBy, ?string $barcode, ?string $name, ?string $note)
    {
        $this->tenantId = $tenantId; $this->branchId = $branchId; $this->requestedBy = $requestedBy;
        $this->barcode = $barcode; $this->name = $name; $this->note = $note; $this->createdAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function setStatus(string $s): void { $this->status = $s; }
    public function toArray(): array
    {
        return ['id' => $this->id, 'barcode' => $this->barcode, 'name' => $this->name, 'note' => $this->note,
            'status' => $this->status, 'createdAt' => $this->createdAt->format(DATE_ATOM)];
    }
}
