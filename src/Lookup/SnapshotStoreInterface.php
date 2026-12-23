<?php
namespace App\Lookup;

/** Tenant-scoped saved copy of last known product data. */
interface SnapshotStoreInterface
{
    public function save(int $tenantId, ProductData $product, \DateTimeImmutable $fetchedAt): void;

    /** @return array{0: ProductData, 1: \DateTimeImmutable}|null */
    public function findByBarcode(int $tenantId, string $barcode): ?array;

    /** Candidate pool for fuzzy ranking (a small shop catalogue fits comfortably in memory). @return array<int, array{0: ProductData, 1: \DateTimeImmutable}> */
    public function all(int $tenantId, int $limit): array;
}
