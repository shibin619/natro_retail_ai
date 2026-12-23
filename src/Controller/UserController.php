<?php
namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Exactly one Owner per tenant: nobody can create or promote another. Owners add managers; managers add staff. */
#[Route('/api/users')]
#[IsGranted('ROLE_MANAGER')]
final class UserController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $me): JsonResponse
    {
        $rows = $this->em->getRepository(User::class)->findBy(['tenantId' => $me->getTenantId()], ['id' => 'ASC'], 200);
        return new JsonResponse(['items' => array_map(static fn (User $u) => ['id' => $u->getId(), 'email' => $u->getEmail(), 'role' => $u->getRole(), 'active' => $u->isActive()], $rows)]);
    }

    #[Route('', methods: ['POST'])]
    public function add(Request $r, #[CurrentUser] User $me): JsonResponse
    {
        $b = $r->toArray();
        $email = mb_strtolower(trim((string) ($b['email'] ?? '')));
        $role = ['manager' => User::MANAGER, 'staff' => User::STAFF][$b['role'] ?? ''] ?? null;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $role === null) { return new JsonResponse(['error' => 'invalid'], 422); }
        if ($role === User::MANAGER && $me->getRole() !== User::OWNER) { return new JsonResponse(['error' => 'only_owner_adds_managers'], 403); }
        if ($this->em->getRepository(User::class)->findOneBy(['email' => $email])) { return new JsonResponse(['error' => 'email_in_use'], 409); }
        $u = new User($me->getTenantId(), $me->getBranchId(), $email, $role);
        $this->em->persist($u);
        $this->em->persist(new AuditLog($me->getTenantId(), $me->getId(), 'user.added', ['email' => $email, 'role' => $role]));
        $this->em->flush();
        return new JsonResponse(['id' => $u->getId(), 'email' => $email, 'role' => $role], 201);
    }

    #[Route('/{id}/disable', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function disable(int $id, #[CurrentUser] User $me): JsonResponse
    {
        $u = $this->em->getRepository(User::class)->findOneBy(['id' => $id, 'tenantId' => $me->getTenantId()]);
        if (!$u) { return new JsonResponse(['error' => 'not_found'], 404); }
        if ($u->getRole() === User::OWNER) { return new JsonResponse(['error' => 'owner_cannot_be_disabled'], 403); }
        if ($u->getRole() === User::MANAGER && $me->getRole() !== User::OWNER) { return new JsonResponse(['error' => 'only_owner_disables_managers'], 403); }
        $u->disable();
        foreach ($this->em->getRepository(\App\Entity\Device::class)->findBy(['tenantId' => $me->getTenantId(), 'userId' => $u->getId()]) as $d) { $d->revoke(); }
        $this->em->persist(new AuditLog($me->getTenantId(), $me->getId(), 'user.disabled', ['id' => $id]));
        $this->em->flush();
        return new JsonResponse(['status' => 'disabled']);
    }
}
