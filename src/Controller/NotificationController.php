<?php
namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/notifications')]
#[IsGranted('ROLE_MANAGER')]
final class NotificationController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $rows = $this->em->getRepository(Notification::class)->findBy(['tenantId' => $user->getTenantId()], ['id' => 'DESC'], 60);
        $isOwner = $user->getRole() === User::OWNER;
        $rows = array_values(array_filter($rows, static fn (Notification $n) => $isOwner || $n->getAudience() !== User::OWNER));
        return new JsonResponse([
            'unread' => count(array_filter($rows, static fn (Notification $n) => !$n->toArray()['read'])),
            'items' => array_map(static fn (Notification $n) => $n->toArray(), $rows),
        ]);
    }

    #[Route('/read-all', methods: ['POST'])]
    public function readAll(#[CurrentUser] User $user): JsonResponse
    {
        foreach ($this->em->getRepository(Notification::class)->findBy(['tenantId' => $user->getTenantId()]) as $n) {
            if ($user->getRole() === User::OWNER || $n->getAudience() !== User::OWNER) { $n->markRead(); }
        }
        $this->em->flush();
        return new JsonResponse(['status' => 'ok']);
    }
}
