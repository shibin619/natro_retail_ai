<?php
namespace App\Service;

use App\Lookup\AliasResolverInterface;
use App\Lookup\TextNormalizer;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineAliasStore implements AliasResolverInterface
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function barcodesFor(int $tenantId, string $text): array
    {
        $rows = $this->em->createQuery("SELECT a.barcode FROM App\Entity\AliasSuggestion a WHERE a.tenantId = :t AND a.aliasNorm = :n AND a.status = 'approved'")
            ->setParameters(['t' => $tenantId, 'n' => TextNormalizer::normalize($text)])->getScalarResult();
        return array_values(array_unique(array_column($rows, 'barcode')));
    }

    /** @return array<string, string[]> barcode => approved aliases (merged into the offline catalogue) */
    public function approvedMap(int $tenantId): array
    {
        $rows = $this->em->createQuery("SELECT a.barcode, a.alias FROM App\Entity\AliasSuggestion a WHERE a.tenantId = :t AND a.status = 'approved'")
            ->setParameter('t', $tenantId)->getArrayResult();
        $map = [];
        foreach ($rows as $r) { $map[$r['barcode']][] = $r['alias']; }
        return $map;
    }
}
