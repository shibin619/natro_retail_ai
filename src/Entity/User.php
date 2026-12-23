<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface
{
    public const OWNER = 'ROLE_OWNER';
    public const MANAGER = 'ROLE_MANAGER';
    public const STAFF = 'ROLE_STAFF';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(nullable: true)]
    private ?int $branchId = null;
    /** One account belongs to one tenant in the pilot, so email is globally unique. */
    #[ORM\Column(length: 190, unique: true)]
    private string $email;
    #[ORM\Column(length: 20)]
    private string $role;
    #[ORM\Column(length: 16)]
    private string $status = 'active';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $tenantId, ?int $branchId, string $email, string $role)
    {
        $this->tenantId = $tenantId; $this->branchId = $branchId;
        $this->email = mb_strtolower(trim($email)); $this->role = $role;
        $this->createdAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getBranchId(): ?int { return $this->branchId; }
    public function getEmail(): string { return $this->email; }
    public function getRole(): string { return $this->role; }
    public function setRole(string $r): void { $this->role = $r; }
    public function isActive(): bool { return $this->status === 'active'; }
    public function disable(): void { $this->status = 'disabled'; }
    public function getRoles(): array { return [$this->role]; }
    public function eraseCredentials(): void {}
    public function getUserIdentifier(): string { return $this->email; }
}
