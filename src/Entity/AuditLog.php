<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Append-only. No update or delete paths exist in application code. */
#[ORM\Entity]
#[ORM\Table(name: 'audit_log')]
#[ORM\Index(name: 'idx_audit_tenant_time', columns: ['tenant_id', 'created_at'])]
class AuditLog
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(nullable: true)]
    private ?int $tenantId;
    #[ORM\Column(nullable: true)]
    private ?int $userId;
    #[ORM\Column(length: 64)]
    private string $action;
    #[ORM\Column(type: 'json')]
    private array $detail;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(?int $tenantId, ?int $userId, string $action, array $detail = [])
    { $this->tenantId = $tenantId; $this->userId = $userId; $this->action = $action; $this->detail = $detail; $this->createdAt = new \DateTimeImmutable(); }
}
