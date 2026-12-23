<?php
namespace App\Controller;

use App\Connector\ConnectorFactory;
use App\Entity\SearchLog;
use App\Entity\User;
use App\Lookup\LookupQuery;
use App\Lookup\LookupService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class LookupController
{
    public function __construct(
        private readonly LookupService $lookup,
        private readonly ConnectorFactory $connectors,
        private readonly EntityManagerInterface $em,
        private readonly \App\Service\NotificationService $notifications,
    ) {}

    #[Route('/api/lookup', methods: ['GET'])]
    public function lookup(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $type = (string) $r->query->get('type', 'text');
        $q = mb_substr(trim((string) $r->query->get('q', '')), 0, 120);
        if (!in_array($type, ['barcode', 'text'], true) || $q === '') {
            return new JsonResponse(['error' => 'bad_request'], 400);
        }
        // Tenant always comes from the authenticated user, never from the request.
        $tenantId = $user->getTenantId();
        try {
            $connector = $this->connectors->forTenant($tenantId);
        } catch (\Throwable) {
            $connector = null;   // misconfigured or unreachable source: fall back to saved data, flagged outdated
        }
        $result = $this->lookup->lookup($tenantId, $connector, new LookupQuery($type, $q));

        $this->em->persist(new SearchLog($tenantId, $user->getBranchId(), (int) $user->getId(), $type, $q, $result->mode, $result->status, count($result->items), $result->latencyMs, (string) $r->query->get('via', 'typed')));
        $this->em->flush();
        if ($result->mode === 'saved') {
            // Tell the owner the live source is failing, at most once an hour.
            $this->notifications->notify($tenantId, User::OWNER, 'source_down', 'The live price source could not be reached. Staff are seeing saved, possibly outdated prices.', 60);
        }

        return new JsonResponse($result->toArray());
    }
}
