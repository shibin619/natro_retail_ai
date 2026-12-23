<?php
namespace App\Tests\Unit;

use App\Lookup\ConnectorInterface;
use App\Lookup\InMemorySnapshotStore;
use App\Lookup\LookupQuery;
use App\Lookup\LookupResult;
use App\Lookup\LookupService;
use App\Lookup\ProductData;
use App\Lookup\SourceUnavailableException;
use PHPUnit\Framework\TestCase;

final class LookupServiceTest extends TestCase
{
    private function connector(bool $down, array $products = []): ConnectorInterface
    {
        return new class($down, $products) implements ConnectorInterface {
            public int $calls = 0;
            public function __construct(private bool $down, private array $products) {}
            public function findByBarcode(string $barcode, float $t): ?ProductData
            {
                $this->calls++;
                if ($this->down) { throw new SourceUnavailableException('down'); }
                foreach ($this->products as $p) { if ($p->barcode === $barcode) { return $p; } }
                return null;
            }
            public function search(string $text, int $limit, float $t): array
            {
                $this->calls++;
                if ($this->down) { throw new SourceUnavailableException('down'); }
                return array_values(array_filter($this->products, fn ($p) => stripos($p->name, $text) !== false));
            }
        };
    }

    private function rice(): ProductData { return new ProductData('0012345', 'Ponni Rice 1kg', '70.00', '65.00', 'kg'); }

    public function testLiveHitIsLiveAndSaved(): void
    {
        $store = new InMemorySnapshotStore();
        $svc = new LookupService($store);
        $r = $svc->lookup(1, $this->connector(false, [$this->rice()]), new LookupQuery('barcode', '0012345'));
        $this->assertSame(LookupResult::FOUND, $r->status);
        $this->assertSame(LookupResult::MODE_LIVE, $r->mode);
        $this->assertNotNull($store->findByBarcode(1, '0012345'));
    }

    public function testLeadingZerosPreserved(): void
    {
        $svc = new LookupService(new InMemorySnapshotStore());
        $r = $svc->lookup(1, $this->connector(false, [$this->rice()]), new LookupQuery('barcode', '12345'));
        $this->assertSame(LookupResult::NOT_FOUND, $r->status);
    }

    public function testFallbackIsMarkedOutdatedWithTime(): void
    {
        $store = new InMemorySnapshotStore();
        $svc = new LookupService($store);
        $svc->lookup(1, $this->connector(false, [$this->rice()]), new LookupQuery('barcode', '0012345'));
        $r = $svc->lookup(1, $this->connector(true), new LookupQuery('barcode', '0012345'));
        $this->assertSame(LookupResult::MODE_SAVED, $r->mode);
        $this->assertTrue($r->toArray()['outdated']);
        $this->assertNotNull($r->lastFetchedAt);
        $this->assertNotNull($r->warning);
    }

    public function testRetriesOnceThenFallsBack(): void
    {
        $c = $this->connector(true);
        (new LookupService(new InMemorySnapshotStore()))->lookup(1, $c, new LookupQuery('text', 'rice'));
        $this->assertSame(2, $c->calls);
    }

    public function testTenantIsolationOfSavedData(): void
    {
        $store = new InMemorySnapshotStore();
        $svc = new LookupService($store);
        $svc->lookup(1, $this->connector(false, [$this->rice()]), new LookupQuery('barcode', '0012345'));
        $r = $svc->lookup(2, $this->connector(true), new LookupQuery('barcode', '0012345'));
        $this->assertSame(LookupResult::NOT_FOUND, $r->status);
    }

    public function testMultipleMatchesAreNotAutoSelected(): void
    {
        $a = new ProductData('1', 'Rice Ponni', '1', '1');
        $b = new ProductData('2', 'Rice Basmati', '1', '1');
        $r = (new LookupService(new InMemorySnapshotStore()))->lookup(1, $this->connector(false, [$a, $b]), new LookupQuery('text', 'rice'));
        $this->assertSame(LookupResult::MULTIPLE, $r->status);
    }
}
