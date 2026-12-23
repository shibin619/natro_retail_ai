<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Field-level journal of what an import changed, enabling a version-checked rollback. */
#[ORM\Entity]
#[ORM\Table(name: 'import_change')]
#[ORM\Index(name: 'idx_change_job', columns: ['tenant_id', 'job_id'])]
class ImportChange
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column]
    private int $jobId;
    #[ORM\Column(length: 64)]
    private string $barcode;
    /** null = the product did not exist before this import */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $beforeJson;
    #[ORM\Column(length: 40)]
    private string $afterFingerprint;

    public function __construct(int $tenantId, int $jobId, string $barcode, ?string $beforeJson, string $afterFingerprint)
    { $this->tenantId = $tenantId; $this->jobId = $jobId; $this->barcode = $barcode; $this->beforeJson = $beforeJson; $this->afterFingerprint = $afterFingerprint; }
    public function getBarcode(): string { return $this->barcode; }
    public function getBeforeJson(): ?string { return $this->beforeJson; }
    public function getAfterFingerprint(): string { return $this->afterFingerprint; }
}
