<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'device')]
#[ORM\Index(name: 'idx_device_user', columns: ['tenant_id', 'user_id'])]
class Device
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column]
    private int $userId;
    /** SHA-256 of the bearer token. The token itself is never stored. */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;
    #[ORM\Column(length: 80)]
    private string $label;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column]
    private \DateTimeImmutable $lastSeenAt;
    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(int $tenantId, int $userId, string $tokenHash, string $label, \DateTimeImmutable $expiresAt)
    {
        $this->tenantId = $tenantId; $this->userId = $userId; $this->tokenHash = $tokenHash;
        $this->label = mb_substr($label, 0, 80); $this->expiresAt = $expiresAt;
        $this->createdAt = $this->lastSeenAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getUserId(): int { return $this->userId; }
    public function getLabel(): string { return $this->label; }
    public function touch(): void { $this->lastSeenAt = new \DateTimeImmutable(); }
    public function revoke(): void { $this->revokedAt = new \DateTimeImmutable(); }
    public function isValid(): bool { return $this->revokedAt === null && $this->expiresAt > new \DateTimeImmutable(); }
}
