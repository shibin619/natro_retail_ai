<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'branch')]
#[ORM\UniqueConstraint(name: 'uniq_branch_tenant_code', columns: ['tenant_id', 'code'])]
class Branch
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(length: 160)]
    private string $name;
    #[ORM\Column(length: 40)]
    private string $code;

    public function __construct(int $tenantId, string $name, string $code) { $this->tenantId = $tenantId; $this->name = $name; $this->code = $code; }
    public function getId(): ?int { return $this->id; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getName(): string { return $this->name; }
}
