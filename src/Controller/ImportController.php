<?php
namespace App\Controller;

use App\Entity\ImportConflict;
use App\Entity\ImportJob;
use App\Entity\User;
use App\Service\ImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/imports')]
#[IsGranted('ROLE_MANAGER')]
final class ImportController
{
    public function __construct(private readonly ImportService $imports, private readonly EntityManagerInterface $em) {}

    /** multipart: file, optional mapping (JSON), optional apply=1 */
    #[Route('', methods: ['POST'])]
    public function upload(Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $file = $r->files->get('file');
        if (!$file) { return new JsonResponse(['error' => 'file_required'], 422); }
        $mapping = json_decode((string) $r->request->get('mapping', '[]'), true);
        $mapping = is_array($mapping) ? $mapping : [];
        try {
            $staged = $this->imports->stage($user->getTenantId(), (int) $user->getId(), $file, $mapping);
            $out = ['jobId' => $staged['job']->getId(), 'status' => $staged['job']->getStatus(), 'headers' => $staged['headers'], 'suggestedMapping' => $staged['suggested']];
            if ($mapping) { $out['report'] = $this->imports->run($staged['job'], $mapping, $r->request->get('apply') === '1'); }
            return new JsonResponse($out, 201);
        } catch (\InvalidArgumentException|\LengthException $e) {
            return new JsonResponse(['error' => 'invalid_import', 'message' => $e->getMessage()], 422);
        }
    }

    #[Route('', methods: ['GET'])]
    public function list(#[CurrentUser] User $user): JsonResponse
    {
        $rows = $this->em->getRepository(ImportJob::class)->findBy(['tenantId' => $user->getTenantId()], ['id' => 'DESC'], 50);
        return new JsonResponse(['items' => array_map(fn (ImportJob $j) => $j->toArray(), $rows)]);
    }

    #[Route('/{id}/apply', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function apply(int $id, Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $job = $this->job($id, $user);
        if (!$job) { return new JsonResponse(['error' => 'not_found'], 404); }
        $mapping = $r->toArray()['mapping'] ?? [];
        try { return new JsonResponse($this->imports->run($job, is_array($mapping) ? $mapping : [], true)); }
        catch (\InvalidArgumentException|\LengthException $e) { return new JsonResponse(['error' => 'invalid_import', 'message' => $e->getMessage()], 422); }
    }

    #[Route('/{id}/rollback', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rollback(int $id, #[CurrentUser] User $user): JsonResponse
    {
        $job = $this->job($id, $user);
        if (!$job) { return new JsonResponse(['error' => 'not_found'], 404); }
        try { return new JsonResponse($this->imports->rollback($job)); }
        catch (\DomainException $e) { return new JsonResponse(['error' => 'cannot_rollback', 'message' => $e->getMessage()], 409); }
    }

    #[Route('/conflicts', methods: ['GET'])]
    public function conflicts(#[CurrentUser] User $user): JsonResponse
    {
        $rows = $this->em->getRepository(ImportConflict::class)->findBy(['tenantId' => $user->getTenantId(), 'status' => 'open'], ['id' => 'ASC'], 200);
        return new JsonResponse(['items' => array_map(fn (ImportConflict $c) => $c->toArray(), $rows)]);
    }

    #[Route('/conflicts/{id}', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolve(int $id, Request $r, #[CurrentUser] User $user): JsonResponse
    {
        $c = $this->em->getRepository(ImportConflict::class)->findOneBy(['id' => $id, 'tenantId' => $user->getTenantId()]);
        if (!$c) { return new JsonResponse(['error' => 'not_found'], 404); }
        $action = (string) ($r->toArray()['action'] ?? '');
        if (!in_array($action, ['keep', 'replace'], true)) { return new JsonResponse(['error' => 'bad_action'], 422); }
        try { $this->imports->resolveConflict($c, $action); } catch (\DomainException $e) { return new JsonResponse(['error' => 'resolved'], 409); }
        return new JsonResponse($c->toArray());
    }

    private function job(int $id, User $user): ?ImportJob
    {
        return $this->em->getRepository(ImportJob::class)->findOneBy(['id' => $id, 'tenantId' => $user->getTenantId()]);
    }
}
