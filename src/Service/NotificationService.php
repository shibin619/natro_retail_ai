<?php
namespace App\Service;

use App\Entity\Notification;
use Doctrine\ORM\EntityManagerInterface;

final class NotificationService
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    /** @param string $audience ROLE_OWNER|ROLE_MANAGER. $dedupeMinutes>0 suppresses repeats of the same type. */
    public function notify(int $tenantId, string $audience, string $type, string $message, int $dedupeMinutes = 0): void
    {
        if ($dedupeMinutes > 0) {
            $recent = (int) $this->em->createQuery('SELECT COUNT(n.id) FROM App\Entity\Notification n WHERE n.tenantId = :t AND n.type = :ty AND n.createdAt > :since')
                ->setParameters(['t' => $tenantId, 'ty' => $type, 'since' => new \DateTimeImmutable("-$dedupeMinutes minutes")])->getSingleScalarResult();
            if ($recent > 0) { return; }
        }
        $this->em->persist(new Notification($tenantId, $audience, $type, $message));
        $this->em->flush();
    }
}
