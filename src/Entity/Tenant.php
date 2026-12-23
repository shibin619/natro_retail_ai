<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tenant')]
class Tenant
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 160)]
    private string $name;
    #[ORM\Column(length: 80, unique: true)]
    private string $slug;
    /** Per-tenant switches, e.g. {"browserSpeech": false, "offlineLeaseHours": 72} */
    #[ORM\Column(type: 'json')]
    private array $settings = [];
    #[ORM\Column(length: 16)]
    private string $status = 'active';

    public function __construct(string $name, string $slug) { $this->name = $name; $this->slug = $slug; }
    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getSlug(): string { return $this->slug; }
    public function getSettings(): array { return $this->settings; }
    public function setSettings(array $s): void { $this->settings = $s; }
    public function isActive(): bool { return $this->status === 'active'; }
}
