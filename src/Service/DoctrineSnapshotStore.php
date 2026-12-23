<?php
namespace App\Service;

use App\Entity\ProductSnapshot;
use App\Lookup\ProductData;
use App\Lookup\SnapshotStoreInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSnapshotStore implements SnapshotStoreInterface
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function save(int $tenantId, ProductData $product, \DateTimeImmutable $fetchedAt): void
    {
        if ($product->barcode === '') { return; }
        $repo = $this->em->getRepository(ProductSnapshot::class);
        $row = $repo->findOneBy(['tenantId' => $tenantId, 'barcode' => $product->barcode]) ?? new ProductSnapshot($tenantId, $product->barcode);
        $row->apply($product, $fetchedAt);
        $this->em->persist($row);
        $this->em->flush();
    }

    public function findByBarcode(int $tenantId, string $barcode): ?array
    {
        $row = $this->em->getRepository(ProductSnapshot::class)->findOneBy(['tenantId' => $tenantId, 'barcode' => $barcode]);
        return $row ? $this->pair($row) : null;
    }

    public function all(int $tenantId, int $limit): array
    {
        $rows = $this->em->getRepository(ProductSnapshot::class)->findBy(['tenantId' => $tenantId], ['id' => 'ASC'], $limit);
        return array_map(fn (ProductSnapshot $r) => $this->pair($r), $rows);
    }

    private function pair(ProductSnapshot $r): array
    {
        return [new ProductData($r->getBarcode(), $r->getName(), $r->getMrp(), $r->getSellingPrice(), $r->getUnit(), $r->getStock(), $r->getSourceAsOf(), $r->getAliases()), $r->getFetchedAt()];
    }
}
