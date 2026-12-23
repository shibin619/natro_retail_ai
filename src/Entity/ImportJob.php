<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'import_job')]
#[ORM\Index(name: 'idx_import_tenant', columns: ['tenant_id', 'created_at'])]
#[ORM\UniqueConstraint(name: 'uniq_import_idem', columns: ['tenant_id', 'idempotency_key'])]
class ImportJob
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column]
    private int $userId;
    #[ORM\Column(length: 190)]
    private string $filename;
    /** Private storage path relative to var/uploads. Never web-served. */
    #[ORM\Column(length: 255)]
    private string $storedPath;
    /** sha256(file) + mapping hash: re-uploading the same file with the same mapping is a no-op. */
    #[ORM\Column(length: 80)]
    private string $idempotencyKey;
    #[ORM\Column(length: 16)]
    private string $status = 'previewed';   // previewed | applied | rolled_back
    #[ORM\Column(type: 'json')]
    private array $report = [];
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $appliedAt = null;

    public function __construct(int $tenantId, int $userId, string $filename, string $storedPath, string $idempotencyKey)
    {
        $this->tenantId = $tenantId; $this->userId = $userId; $this->filename = mb_substr($filename, 0, 190);
        $this->storedPath = $storedPath; $this->idempotencyKey = $idempotencyKey; $this->createdAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getStoredPath(): string { return $this->storedPath; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $s): void { $this->status = $s; if ($s === 'applied') { $this->appliedAt = new \DateTimeImmutable(); } }
    public function setReport(array $r): void { $this->report = $r; }
    public function toArray(): array
    {
        return ['id' => $this->id, 'filename' => $this->filename, 'status' => $this->status, 'report' => $this->report,
            'createdAt' => $this->createdAt->format(DATE_ATOM), 'appliedAt' => $this->appliedAt?->format(DATE_ATOM)];
    }
}
