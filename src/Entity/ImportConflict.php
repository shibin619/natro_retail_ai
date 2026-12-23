<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Same barcode, different product. Never applied automatically; a manager decides. */
#[ORM\Entity]
#[ORM\Table(name: 'import_conflict')]
#[ORM\Index(name: 'idx_conflict_tenant_status', columns: ['tenant_id', 'status'])]
class ImportConflict
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column]
    private int $jobId;
    #[ORM\Column(length: 64)]
    private string $barcode;
    #[ORM\Column(length: 255)]
    private string $existingName;
    #[ORM\Column(type: 'text')]
    private string $incomingJson;
    #[ORM\Column(length: 16)]
    private string $status = 'open';   // open | kept | replaced

    public function __construct(int $tenantId, int $jobId, string $barcode, string $existingName, string $incomingJson)
    { $this->tenantId = $tenantId; $this->jobId = $jobId; $this->barcode = $barcode; $this->existingName = $existingName; $this->incomingJson = $incomingJson; }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getBarcode(): string { return $this->barcode; }
    public function getIncomingJson(): string { return $this->incomingJson; }
    public function isOpen(): bool { return $this->status === 'open'; }
    public function resolve(string $s): void { $this->status = $s; }
    public function toArray(): array
    {
        $in = json_decode($this->incomingJson, true) ?: [];
        return ['id' => $this->id, 'barcode' => $this->barcode, 'existingName' => $this->existingName, 'incomingName' => $in['name'] ?? '', 'status' => $this->status];
    }
}
