<?php
namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\Device;
use App\Entity\LoginOtp;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class AuthService
{
    public const STAFF_DEVICE_LIMIT = 3;
    private const OTP_TTL = 600;
    private const DEVICE_TTL_DAYS = 30;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.secret%')] private readonly string $secret,
        #[Autowire('%kernel.environment%')] private readonly string $env,
    ) {}

    /** Always behaves the same for unknown emails (no account enumeration). */
    public function requestOtp(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$user instanceof User || !$user->isActive()) {
            return;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->em->persist(new LoginOtp($email, $this->hash($email, $code), new \DateTimeImmutable('+'.self::OTP_TTL.' seconds')));
        $this->em->persist(new AuditLog($user->getTenantId(), $user->getId(), 'otp.requested'));
        $this->em->flush();

        if ($this->env === 'dev') {
            $this->logger->info('DEV ONLY login code for {email}: {code}', ['email' => $email, 'code' => $code]);
        }
        $this->mailer->send((new Email())->from('no-reply@natro.local')->to($email)
            ->subject('Your Natro Retail AI login code')
            ->text("Your login code is $code. It expires in 10 minutes. If you did not ask for it, ignore this email."));
    }

    /** @return array{token: string, user: User}|null null = invalid code */
    public function verifyOtp(string $email, string $code, string $deviceLabel): ?array
    {
        $email = mb_strtolower(trim($email));
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        $otp = $this->em->getRepository(LoginOtp::class)->findOneBy(['email' => $email, 'consumedAt' => null], ['id' => 'DESC']);
        if (!$user instanceof User || !$user->isActive() || !$otp instanceof LoginOtp || !$otp->isUsable()) {
            return null;
        }
        $otp->registerAttempt();
        if (!hash_equals($otp->getCodeHash(), $this->hash($email, trim($code)))) {
            $this->em->flush();
            return null;
        }
        $otp->consume();

        if ($user->getRole() === User::STAFF && $this->activeDevices($user) >= self::STAFF_DEVICE_LIMIT) {
            $this->em->flush();
            throw new \DomainException('device_limit');
        }
        $token = 'nra_'.bin2hex(random_bytes(32));
        $this->em->persist(new Device($user->getTenantId(), (int) $user->getId(), hash('sha256', $token), $deviceLabel ?: 'Device', new \DateTimeImmutable('+'.self::DEVICE_TTL_DAYS.' days')));
        $this->em->persist(new AuditLog($user->getTenantId(), $user->getId(), 'login', ['device' => $deviceLabel]));
        $this->em->flush();
        return ['token' => $token, 'user' => $user];
    }

    public function findDevice(string $token): ?Device
    {
        $d = $this->em->getRepository(Device::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
        return $d instanceof Device && $d->isValid() ? $d : null;
    }

    private function activeDevices(User $u): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(d.id) FROM App\Entity\Device d WHERE d.tenantId = :t AND d.userId = :u AND d.revokedAt IS NULL AND d.expiresAt > :n')
            ->setParameters(['t' => $u->getTenantId(), 'u' => $u->getId(), 'n' => new \DateTimeImmutable()])->getSingleScalarResult();
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, $this->secret);
    }
}
