<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notif_tenant', columns: ['tenant_id', 'read_at', 'created_at'])]
class Notification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    /** Minimum role that should see it: ROLE_OWNER | ROLE_MANAGER */
    #[ORM\Column(length: 20)]
    private string $audience;
    #[ORM\Column(length: 40)]
    private string $type;
    #[ORM\Column(length: 255)]
    private string $message;
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    public function __construct(int $tenantId, string $audience, string $type, string $message)
    { $this->tenantId = $tenantId; $this->audience = $audience; $this->type = $type; $this->message = mb_substr($message, 0, 255); $this->createdAt = new \DateTimeImmutable(); }
    public function getId(): ?int { return $this->id; }
    public function getAudience(): string { return $this->audience; }
    public function markRead(): void { $this->readAt ??= new \DateTimeImmutable(); }
    public function toArray(): array
    { return ['id' => $this->id, 'type' => $this->type, 'message' => $this->message, 'read' => $this->readAt !== null, 'createdAt' => $this->createdAt->format(DATE_ATOM)]; }
}
