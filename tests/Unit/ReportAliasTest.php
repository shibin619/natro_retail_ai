<?php
namespace App\Tests\Unit;

use App\Lookup\AliasResolverInterface;
use App\Lookup\ConnectorInterface;
use App\Lookup\InMemorySnapshotStore;
use App\Lookup\LookupQuery;
use App\Lookup\LookupResult;
use App\Lookup\LookupService;
use App\Lookup\ProductData;
use App\Lookup\SourceUnavailableException;
use App\Report\ReportBuilder;
use PHPUnit\Framework\TestCase;

final class ReportAliasTest extends TestCase
{
    public function testReportSummary(): void
    {
        $row = fn ($q, $mode, $status, $ms, $day = '2026-12-10', $via = 'typed') => ['queryType' => 'text', 'queryText' => $q, 'mode' => $mode, 'status' => $status, 'latencyMs' => $ms, 'createdAt' => $day, 'via' => $via];
        $rows = [$row('rice', 'live', 'found', 100), $row('Rice', 'live', 'multiple', 200), $row('xyz', 'live', 'not_found', 300),
            $row('xyz', 'saved', 'not_found', 5000, '2026-12-11', 'voice'), $row('tea', 'none', 'not_found', 50)];
        $s = (new ReportBuilder())->summarize($rows);
        $this->assertSame(5, $s['totalSearches']);
        $this->assertSame(60.0, $s['liveRatePct']);
        $this->assertSame(20.0, $s['savedFallbackRatePct']);
        $this->assertSame(60.0, $s['notFoundRatePct']);
        $this->assertSame('xyz', $s['topNotFound'][0]['query']);
        $this->assertSame(2, $s['topNotFound'][0]['count']);
        $this->assertSame('rice', $s['topSearched'][0]['query']);   // case-insensitive grouping
        $this->assertSame(5000, $s['p95LatencyMs']);
        $this->assertSame(['typed' => 4, 'voice' => 1], $s['byInput']);
    }

    private function connector(bool $down): ConnectorInterface
    {
        return new class($down) implements ConnectorInterface {
            public function __construct(private bool $down) {}
            private function all(): array { return [new ProductData('1', 'Ponni Rice 1kg', '1', '1'), new ProductData('2', 'Toor Dal 1kg', '1', '1')]; }
            public function findByBarcode(string $b, float $t): ?ProductData
            { if ($this->down) { throw new SourceUnavailableException('x'); } foreach ($this->all() as $p) { if ($p->barcode === $b) { return $p; } } return null; }
            public function search(string $x, int $l, float $t): array
            { if ($this->down) { throw new SourceUnavailableException('x'); } return array_values(array_filter($this->all(), fn ($p) => stripos($p->name, $x) !== false)); }
        };
    }

    private function resolver(): AliasResolverInterface
    {
        return new class implements AliasResolverInterface {
            public function barcodesFor(int $tenantId, string $text): array
            { return $tenantId === 1 && \App\Lookup\TextNormalizer::normalize($text) === 'அரிசி பொன்னி' ? ['1'] : []; }
        };
    }

    public function testApprovedAliasFindsProductLiveEvenWhenSourceSearchCannotUnderstand(): void
    {
        $svc = new LookupService(new InMemorySnapshotStore(), 2.0, 3.0, 5.0, null, null, $this->resolver());
        $r = $svc->lookup(1, $this->connector(false), new LookupQuery('text', 'அரிசி பொன்னி'));
        $this->assertSame(LookupResult::FOUND, $r->status);
        $this->assertSame('Ponni Rice 1kg', $r->items[0]['product']->name);
        $this->assertSame(LookupResult::MODE_LIVE, $r->mode);
    }

    public function testAliasAppliesOnlyToItsOwnTenant(): void
    {
        $svc = new LookupService(new InMemorySnapshotStore(), 2.0, 3.0, 5.0, null, null, $this->resolver());
        $r = $svc->lookup(2, $this->connector(false), new LookupQuery('text', 'அரிசி பொன்னி'));
        $this->assertSame(LookupResult::NOT_FOUND, $r->status);
    }

    public function testAliasWorksInSavedFallbackToo(): void
    {
        $store = new InMemorySnapshotStore();
        $svc = new LookupService($store, 2.0, 3.0, 5.0, null, null, $this->resolver());
        $svc->lookup(1, $this->connector(false), new LookupQuery('barcode', '1'));
        $r = $svc->lookup(1, $this->connector(true), new LookupQuery('text', 'அரிசி பொன்னி'));
        $this->assertSame(LookupResult::MODE_SAVED, $r->mode);
        $this->assertSame('Ponni Rice 1kg', $r->items[0]['product']->name);
    }
}
