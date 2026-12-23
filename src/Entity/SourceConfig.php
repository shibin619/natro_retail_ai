<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'source_config')]
#[ORM\Index(name: 'idx_source_tenant', columns: ['tenant_id'])]
class SourceConfig
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column]
    private int $tenantId;
    /** demo | rest */
    #[ORM\Column(length: 16)]
    private string $type;
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $baseUrl = null;
    /** Envelope-encrypted credential (see SecretBox). Never sent to devices or AI providers. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $secretEnc = null;
    /** Non-secret options: SQL column mapping, db user, etc. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $config = [];
    #[ORM\Column]
    private bool $enabled = true;

    public function __construct(int $tenantId, string $type, ?string $baseUrl = null, ?string $secretEnc = null, array $config = [])
    { $this->tenantId = $tenantId; $this->type = $type; $this->baseUrl = $baseUrl; $this->secretEnc = $secretEnc; $this->config = $config; }
    public function getConfig(): array { return $this->config ?? []; }
    public function getTenantId(): int { return $this->tenantId; }
    public function getType(): string { return $this->type; }
    public function getBaseUrl(): ?string { return $this->baseUrl; }
    public function getSecretEnc(): ?string { return $this->secretEnc; }
    public function isEnabled(): bool { return $this->enabled; }
}
