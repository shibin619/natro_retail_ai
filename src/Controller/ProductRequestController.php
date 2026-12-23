<?php
namespace App\Controller;

use App\Entity\ProductRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/product-requests')]
final class ProductRequestController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly \App\Service\NotificationService $notifications) {}

    #[Route('', methods: ['POST'])]
    public function create(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $b = $r->toArray();
        $clip = static fn ($v, int $n) => ($s = trim((string) $v)) === '' ? null : mb_substr($s, 0, $n);
        $barcode = $clip($b['barcode'] ?? null, 64);
        $name = $clip($b['name'] ?? null, 255);
        if ($barcode === null && $name === null) {
            return new JsonResponse(['error' => 'barcode_or_name_required'], 422);
        }
        $req = new ProductRequest($user->getTenantId(), $user->getBranchId(), (int) $user->getId(), $barcode, $name, $clip($b['note'] ?? null, 1000));
        $this->em->persist($req);
        $this->em->flush();
        $this->notifications->notify($user->getTenantId(), User::MANAGER, 'product_request', 'New product request: '.($name ?? $barcode));
        return new JsonResponse($req->toArray(), 201);
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $criteria = ['tenantId' => $user->getTenantId()];
        if ($user->getRole() === User::STAFF) { $criteria['requestedBy'] = $user->getId(); }
        $rows = $this->em->getRepository(ProductRequest::class)->findBy($criteria, ['id' => 'DESC'], 100);
        return new JsonResponse(['items' => array_map(fn (ProductRequest $p) => $p->toArray(), $rows)]);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    #[IsGranted('ROLE_MANAGER')]
    public function update(int $id, Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $req = $this->em->getRepository(ProductRequest::class)->findOneBy(['id' => $id, 'tenantId' => $user->getTenantId()]);
        if (!$req instanceof ProductRequest) {
            return new JsonResponse(['error' => 'not_found'], 404);   // out-of-scope looks the same as missing
        }
        $status = (string) ($r->toArray()['status'] ?? '');
        if (!in_array($status, ProductRequest::STATUSES, true)) {
            return new JsonResponse(['error' => 'bad_status'], 422);
        }
        $req->setStatus($status);
        $this->em->flush();
        return new JsonResponse($req->toArray());
    }
}
