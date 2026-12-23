<?php
namespace App\Controller;

use App\Entity\AliasSuggestion;
use App\Entity\User;
use App\Lookup\TextNormalizer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Names in Tamil/Malayalam/English that people use for a product. Staff suggest, a manager approves. */
#[Route('/api/aliases')]
final class AliasController
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    #[Route('', methods: ['POST'])]
    public function suggest(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $b = $r->toArray();
        $barcode = trim((string) ($b['barcode'] ?? ''));
        $alias = trim((string) ($b['alias'] ?? ''));
        $lang = in_array($b['language'] ?? null, ['en', 'ta', 'ml'], true) ? $b['language'] : null;
        $norm = TextNormalizer::normalize($alias);
        if ($barcode === '' || mb_strlen($norm) < 2 || mb_strlen($alias) > 160) { return new JsonResponse(['error' => 'invalid'], 422); }
        // Managers' own entries are trusted; staff entries and anything labelled "ai" wait for approval.
        $origin = $user->getRole() === User::STAFF ? 'staff' : (($b['origin'] ?? '') === 'ai' ? 'ai' : 'manager');
        $a = new AliasSuggestion($user->getTenantId(), mb_substr($barcode, 0, 64), $alias, mb_substr($norm, 0, 160), $lang, $origin, (int) $user->getId());
        if ($origin === 'manager') { $a->setStatus('approved'); }
        $this->em->persist($a); $this->em->flush();
        return new JsonResponse($a->toArray(), 201);
    }

    #[Route('', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function pending(#[CurrentUser] User $user): JsonResponse
    {
        $rows = $this->em->getRepository(AliasSuggestion::class)->findBy(['tenantId' => $user->getTenantId(), 'status' => 'pending'], ['id' => 'ASC'], 200);
        return new JsonResponse(['items' => array_map(static fn (AliasSuggestion $a) => $a->toArray(), $rows)]);
    }

    #[Route('/{id}', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function review(int $id, Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $a = $this->em->getRepository(AliasSuggestion::class)->findOneBy(['id' => $id, 'tenantId' => $user->getTenantId()]);
        if (!$a) { return new JsonResponse(['error' => 'not_found'], 404); }
        $action = (string) ($r->toArray()['action'] ?? '');
        if (!in_array($action, ['approve', 'reject'], true)) { return new JsonResponse(['error' => 'bad_action'], 422); }
        $a->setStatus($action === 'approve' ? 'approved' : 'rejected');
        $this->em->flush();
        return new JsonResponse($a->toArray());
    }
}
