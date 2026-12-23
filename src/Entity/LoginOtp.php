<?php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'login_otp')]
#[ORM\Index(name: 'idx_otp_email', columns: ['email'])]
class LoginOtp
{
    public const MAX_ATTEMPTS = 5;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 190)]
    private string $email;
    #[ORM\Column(length: 64)]
    private string $codeHash;
    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;
    #[ORM\Column]
    private int $attempts = 0;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $consumedAt = null;

    public function __construct(string $email, string $codeHash, \DateTimeImmutable $expiresAt)
    { $this->email = $email; $this->codeHash = $codeHash; $this->expiresAt = $expiresAt; }
    public function getCodeHash(): string { return $this->codeHash; }
    public function registerAttempt(): void { $this->attempts++; }
    public function consume(): void { $this->consumedAt = new \DateTimeImmutable(); }
    public function isUsable(): bool
    { return $this->consumedAt === null && $this->attempts < self::MAX_ATTEMPTS && $this->expiresAt > new \DateTimeImmutable(); }
}
