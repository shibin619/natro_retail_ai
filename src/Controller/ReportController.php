<?php
namespace App\Controller;

use App\Entity\User;
use App\Report\ReportBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ReportController
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly ReportBuilder $builder) {}

    #[Route('/api/reports/summary', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function summary(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $days = max(1, min(90, (int) $r->query->get('days', 7)));
        $rows = $this->em->createQuery('SELECT l.queryType, l.queryText, l.mode, l.status, l.latencyMs, l.createdAt, l.via
            FROM App\Entity\SearchLog l WHERE l.tenantId = :t AND l.createdAt >= :since ORDER BY l.createdAt DESC')
            ->setParameters(['t' => $user->getTenantId(), 'since' => new \DateTimeImmutable("-$days days")])
            ->setMaxResults(20000)->getArrayResult();
        foreach ($rows as &$row) { $row['createdAt'] = $row['createdAt']->format('Y-m-d'); }
        return new JsonResponse(['days' => $days] + $this->builder->summarize($rows));
    }
}
