<?php
namespace App\Connector;

use App\Lookup\ConnectorInterface;
use App\Lookup\LocalSourceInterface;
use App\Lookup\ProductData;
use App\Lookup\SnapshotStoreInterface;

/**
 * Source type "excel": the shop's catalogue was imported from Excel/CSV into this app.
 * Freshness is the import time (sourceAsOf), shown to the user, so it is never passed off as a live ERP read.
 */
final class LocalCatalogueConnector implements ConnectorInterface, LocalSourceInterface
{
    public function __construct(private readonly SnapshotStoreInterface $store, private readonly int $tenantId) {}

    public function findByBarcode(string $barcode, float $timeoutSeconds): ?ProductData
    {
        return $this->store->findByBarcode($this->tenantId, $barcode)[0] ?? null;
    }

    public function search(string $text, int $limit, float $timeoutSeconds): array
    {
        return array_map(static fn (array $r) => $r[0], $this->store->all($this->tenantId, 2000));
    }
}
