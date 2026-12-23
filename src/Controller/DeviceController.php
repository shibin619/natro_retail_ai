<?php
namespace App\Controller;

use App\Entity\Device;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/devices')]
#[IsGranted('ROLE_MANAGER')]
final class DeviceController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $rows = $this->em->getRepository(Device::class)->findBy(['tenantId' => $user->getTenantId()], ['id' => 'DESC'], 200);
        return new JsonResponse(['items' => array_map(fn (Device $d) => ['id' => $d->getId(), 'userId' => $d->getUserId(), 'label' => $d->getLabel(), 'active' => $d->isValid()], $rows)]);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function revoke(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $d = $this->em->getRepository(Device::class)->findOneBy(['id' => $id, 'tenantId' => $user->getTenantId()]);
        if (!$d instanceof Device) { return new JsonResponse(['error' => 'not_found'], 404); }
        $d->revoke();
        $this->em->flush();
        return new JsonResponse(['status' => 'revoked']);
    }
}
