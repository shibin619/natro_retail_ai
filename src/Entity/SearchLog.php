<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'search_log')]
#[ORM\Index(name: 'idx_search_tenant_time', columns: ['tenant_id', 'created_at'])]
class SearchLog
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    #[ORM\Column(nullable: true)]
    private ?int $branchId;
    #[ORM\Column]
    private int $userId;
    #[ORM\Column(length: 16)]
    private string $queryType;
    #[ORM\Column(length: 255)]
    private string $queryText;
    #[ORM\Column(length: 16)]
    private string $mode;
    #[ORM\Column(length: 16)]
    private string $status;
    #[ORM\Column]
    private int $resultCount;
    #[ORM\Column]
    private int $latencyMs;
    /** typed | scan | voice */
    #[ORM\Column(length: 8, options: ['default' => 'typed'])]
    private string $via = 'typed';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(int $tenantId, ?int $branchId, int $userId, string $queryType, string $queryText, string $mode, string $status, int $resultCount, int $latencyMs, string $via = 'typed')
    {
        $this->via = in_array($via, ['typed', 'scan', 'voice'], true) ? $via : 'typed';
        $this->tenantId = $tenantId; $this->branchId = $branchId; $this->userId = $userId;
        $this->queryType = $queryType; $this->queryText = mb_substr($queryText, 0, 255);
        $this->mode = $mode; $this->status = $status; $this->resultCount = $resultCount;
        $this->latencyMs = $latencyMs; $this->createdAt = new \DateTimeImmutable();
    }
}
