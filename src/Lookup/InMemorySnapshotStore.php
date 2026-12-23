<?php
namespace App\Lookup;

/** Test/dev helper implementing the same tenant-scoped contract as the DB store. */
final class InMemorySnapshotStore implements SnapshotStoreInterface
{
    /** @var array<int, array<string, array{0: ProductData, 1: \DateTimeImmutable}>> */
    private array $data = [];

    public function save(int $tenantId, ProductData $product, \DateTimeImmutable $fetchedAt): void
    {
        $this->data[$tenantId][$product->barcode] = [$product, $fetchedAt];
    }

    public function findByBarcode(int $tenantId, string $barcode): ?array
    {
        return $this->data[$tenantId][$barcode] ?? null;
    }

    public function all(int $tenantId, int $limit): array
    {
        return array_slice(array_values($this->data[$tenantId] ?? []), 0, $limit);
    }
}
