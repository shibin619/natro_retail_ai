<?php
namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\ImportChange;
use App\Entity\ImportConflict;
use App\Entity\ImportJob;
use App\Import\CsvReader;
use App\Import\ImportProcessor;
use App\Import\TableReaderInterface;
use App\Import\XlsxReader;
use App\Lookup\ProductData;
use App\Lookup\SnapshotStoreInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImportService
{
    public const MAX_BYTES = 10_000_000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SnapshotStoreInterface $store,
        private readonly CsvReader $csv,
        private readonly XlsxReader $xlsx,
        private readonly ImportProcessor $processor,
        private readonly NotificationService $notifications,
        #[Autowire('%kernel.project_dir%/var/uploads')] private readonly string $uploadDir,
    ) {}

    /** Stores the file privately and returns the job plus header suggestions. @return array{job: ImportJob, headers: string[], suggested: array<string,string>} */
    public function stage(int $tenantId, int $userId, UploadedFile $file, array $mapping = []): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['csv', 'txt', 'xlsx'], true)) { throw new \InvalidArgumentException('Only .csv or .xlsx files are accepted.'); }
        if ($file->getSize() > self::MAX_BYTES) { throw new \InvalidArgumentException('File is larger than 10 MB.'); }
        $head = (string) file_get_contents($file->getPathname(), false, null, 0, 4);
        if (($ext === 'xlsx') !== str_starts_with($head, 'PK')) { throw new \InvalidArgumentException('File content does not match its extension.'); }

        $sha = hash_file('sha256', $file->getPathname());
        $key = substr($sha, 0, 40).'-'.substr(sha1(json_encode($mapping)), 0, 16);
        $existing = $this->em->getRepository(ImportJob::class)->findOneBy(['tenantId' => $tenantId, 'idempotencyKey' => $key]);
        $dir = $this->uploadDir.'/'.$tenantId;
        if (!is_dir($dir)) { mkdir($dir, 0750, true); }
        $stored = $tenantId.'/'.$sha.'.'.($ext === 'txt' ? 'csv' : $ext);
        if (!is_file($this->uploadDir.'/'.$stored)) { $file->move($dir, $sha.'.'.($ext === 'txt' ? 'csv' : $ext)); }

        $job = $existing ?? new ImportJob($tenantId, $userId, $file->getClientOriginalName(), $stored, $key);
        if ($existing === null) { $this->em->persist($job); $this->em->flush(); }

        $rows = $this->reader($stored)->rows($this->uploadDir.'/'.$stored);
        $first = $rows->current();
        $headers = $first ? array_map('trim', $first['values']) : [];
        return ['job' => $job, 'headers' => $headers, 'suggested' => ImportProcessor::suggestMapping($headers)];
    }

    /** Validate (and optionally apply). Applied jobs are idempotent: a second apply returns the stored report. */
    public function run(ImportJob $job, array $mapping, bool $apply): array
    {
        if ($job->getStatus() === 'applied') { return $job->toArray()['report']; }
        $path = $this->uploadDir.'/'.$job->getStoredPath();
        $now = new \DateTimeImmutable();
        $tenantId = $job->getTenantId();
        $report = $this->processor->process(
            $this->reader($job->getStoredPath())->rows($path), $mapping,
            fn (string $b) => $this->store->findByBarcode($tenantId, $b)[0]->name ?? null, $now);
        $out = $report->toArray();
        $conflictsFull = $report->conflicts;

        if (!$apply) { $job->setReport($out); $this->em->flush(); return $out; }
        if ($report->errors && !$report->products) { return $out + ['applied' => false]; }

        $this->em->wrapInTransaction(function () use ($report, $job, $tenantId, $now, $conflictsFull) {
            foreach ($report->products as $p) {
                $before = $this->store->findByBarcode($tenantId, $p->barcode);
                $this->store->save($tenantId, $p, $now);
                $this->em->persist(new ImportChange($tenantId, (int) $job->getId(), $p->barcode,
                    $before ? json_encode($before[0]->toArray(), JSON_UNESCAPED_UNICODE) : null, $p->fingerprint()));
            }
            foreach ($this->conflictRows($conflictsFull) as $c) {
                $this->em->persist(new ImportConflict($tenantId, (int) $job->getId(), $c['barcode'], $c['existing'], $c['incomingJson']));
            }
            $job->setStatus('applied');
        });
        $out['applied'] = true;
        $job->setReport($out);
        $this->em->persist(new AuditLog($tenantId, null, 'import.applied', ['job' => $job->getId(), 'accepted' => $out['accepted'], 'conflicts' => count($out['conflicts'])]));
        $this->em->flush();
        if ($out['conflicts']) { $this->notifications->notify($tenantId, \App\Entity\User::MANAGER, 'import_conflicts', count($out['conflicts']).' imported products share a barcode with a different existing product. Please review.'); }
        return $out;
    }

    /** Rolls back only rows still in the state this import left them (version check). @return array{restored:int, skipped:int} */
    public function rollback(ImportJob $job): array
    {
        if ($job->getStatus() !== 'applied') { throw new \DomainException('Only applied imports can be rolled back.'); }
        $tenantId = $job->getTenantId();
        $restored = 0; $skipped = 0;
        $changes = $this->em->getRepository(ImportChange::class)->findBy(['tenantId' => $tenantId, 'jobId' => $job->getId()]);
        foreach ($changes as $c) {
            $cur = $this->store->findByBarcode($tenantId, $c->getBarcode());
            if ($cur === null || $cur[0]->fingerprint() !== $c->getAfterFingerprint()) { $skipped++; continue; }   // edited since
            if ($c->getBeforeJson() === null) { $this->deleteSnapshot($tenantId, $c->getBarcode()); }
            else { $this->store->save($tenantId, $this->fromArray(json_decode($c->getBeforeJson(), true)), new \DateTimeImmutable()); }
            $restored++;
        }
        $job->setStatus('rolled_back');
        $this->em->flush();
        return ['restored' => $restored, 'skipped' => $skipped];
    }

    /** @return array<int, array{barcode:string, existing:string, incomingJson:string}> */
    private function conflictRows(array $conflicts): array
    {
        return array_map(static fn (array $c) => ['barcode' => $c['barcode'], 'existing' => $c['existing'],
            'incomingJson' => json_encode($c['data'], JSON_UNESCAPED_UNICODE)], $conflicts);
    }

    /** Manager decision on a conflict: keep the existing product, or replace it with the imported one. */
    public function resolveConflict(ImportConflict $c, string $action): void
    {
        if (!$c->isOpen()) { throw new \DomainException('Already resolved.'); }
        if ($action === 'replace') {
            $this->store->save($c->getTenantId(), $this->fromArray(json_decode($c->getIncomingJson(), true)), new \DateTimeImmutable());
            $c->resolve('replaced');
        } else {
            $c->resolve('kept');
        }
        $this->em->flush();
    }

    private function deleteSnapshot(int $tenantId, string $barcode): void
    {
        $this->em->createQuery('DELETE App\Entity\ProductSnapshot s WHERE s.tenantId = :t AND s.barcode = :b')
            ->setParameters(['t' => $tenantId, 'b' => $barcode])->execute();
    }

    private function fromArray(array $a): ProductData
    {
        return new ProductData($a['barcode'], $a['name'], $a['mrp'], $a['sellingPrice'], $a['unit'], $a['stock'],
            !empty($a['sourceAsOf']) ? new \DateTimeImmutable($a['sourceAsOf']) : null, $a['aliases'] ?? []);
    }

    private function reader(string $stored): TableReaderInterface
    {
        return str_ends_with($stored, '.xlsx') ? $this->xlsx : $this->csv;
    }
}
