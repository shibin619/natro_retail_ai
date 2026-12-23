<?php
namespace App\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Lookup\SnapshotStoreInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Offline catalogue for a device. Tenant comes from the authenticated user only.
 * The lease says how long this device may keep answering offline; a revoked device gets 401 on its next sync
 * and the app wipes its local copy.
 */
final class CatalogueController
{
    private const MIN_LEASE_H = 12;
    private const MAX_LEASE_H = 720;   // 30 days
    private const LIMIT = 5000;

    public function __construct(private readonly SnapshotStoreInterface $store, private readonly EntityManagerInterface $em, private readonly \App\Service\DoctrineAliasStore $aliases) {}

    #[Route('/api/catalogue', methods: ['GET'])]
    public function snapshot(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $tenantId = $user->getTenantId();
        $rows = $this->store->all($tenantId, self::LIMIT);
        $approved = $this->aliases->approvedMap($tenantId);

        $latest = 0;
        foreach ($rows as [, $fetchedAt]) { $latest = max($latest, $fetchedAt->getTimestamp()); }
        // Version changes whenever any product is added, changed or removed.
        $version = sha1(count($rows).'|'.$latest.'|'.implode(',', array_map(static fn ($x) => $x[0]->fingerprint(), $rows)).'|'.json_encode($approved));

        $tenant = $this->em->find(Tenant::class, $tenantId);
        $hours = (int) (($tenant?->getSettings()['offlineLeaseHours'] ?? 72));
        $hours = max(self::MIN_LEASE_H, min(self::MAX_LEASE_H, $hours));
        $now = new \DateTimeImmutable();
        $base = ['version' => $version, 'generatedAt' => $now->format(DATE_ATOM),
            'leaseExpiresAt' => $now->modify("+$hours hours")->format(DATE_ATOM), 'truncated' => count($rows) >= self::LIMIT];

        if ($r->query->get('ifVersion') === $version) {
            return new JsonResponse($base + ['unchanged' => true]);   // lease still renewed
        }
        return new JsonResponse($base + ['unchanged' => false, 'items' => array_map(
            function (array $x) use ($approved) {
                $d = $x[0]->toArray();
                $d['aliases'] = array_values(array_unique(array_merge($d['aliases'], $approved[$d['barcode']] ?? [])));
                return $d + ['fetchedAt' => $x[1]->format(DATE_ATOM)];
            }, $rows)]);
    }
}
