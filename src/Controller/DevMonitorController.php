<?php
namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Developer-only operational view, outside the shop-facing API. Needs the X-Dev-Token header.
 * Shows health and counts only: no product data, no credentials, no search text.
 */
final class DevMonitorController
{
    public function __construct(
        private readonly Connection $db,
        #[Autowire('%env(DEV_MONITOR_TOKEN)%')] private readonly string $token,
    ) {}

    #[Route('/ops/monitor', methods: ['GET'])]
    public function monitor(Request $r): JsonResponse
    {
        if ($this->token === '' || !hash_equals($this->token, (string) $r->headers->get('X-Dev-Token'))) {
            return new JsonResponse(['error' => 'not_found'], 404);   // do not reveal that the route exists
        }
        $since = (new \DateTimeImmutable('-24 hours'))->format('Y-m-d H:i:s');
        $one = fn (string $sql, array $p = []) => (int) $this->db->fetchOne($sql, $p);
        $tenants = $this->db->fetchAllAssociative('SELECT t.id, t.slug, t.status FROM tenant t ORDER BY t.id');
        foreach ($tenants as &$t) {
            $id = (int) $t['id'];
            $t['source'] = $this->db->fetchAssociative('SELECT type, enabled FROM source_config WHERE tenant_id = ?', [$id]) ?: null;
            $t['searches24h'] = $one('SELECT COUNT(*) FROM search_log WHERE tenant_id = ? AND created_at >= ?', [$id, $since]);
            $t['savedFallback24h'] = $one("SELECT COUNT(*) FROM search_log WHERE tenant_id = ? AND created_at >= ? AND mode = 'saved'", [$id, $since]);
            $t['activeDevices'] = $one('SELECT COUNT(*) FROM device WHERE tenant_id = ? AND revoked_at IS NULL', [$id]);
            $t['openRequests'] = $one("SELECT COUNT(*) FROM product_request WHERE tenant_id = ? AND status = 'open'", [$id]);
            $t['openConflicts'] = $one("SELECT COUNT(*) FROM import_conflict WHERE tenant_id = ? AND status = 'open'", [$id]);
        }
        return new JsonResponse(['database' => 'ok', 'time' => date(DATE_ATOM), 'tenants' => $tenants]);
    }
}
