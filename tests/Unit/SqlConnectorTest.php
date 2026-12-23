<?php
namespace App\Tests\Unit;

use App\Connector\SqlConnector;
use App\Lookup\SourceUnavailableException;
use PHPUnit\Framework\TestCase;

final class SqlConnectorTest extends TestCase
{
    private \PDO $pdo;
    private array $map = ['table' => 'items', 'barcode' => 'bc', 'name' => 'nm', 'mrp' => 'mrp', 'sellingPrice' => 'price', 'stock' => 'qty', 'updatedAt' => 'upd', 'activeFlag' => 'active'];

    public function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->exec('CREATE TABLE items (bc TEXT, nm TEXT, mrp REAL, price REAL, qty REAL, upd TEXT, active INTEGER)');
        $ins = $this->pdo->prepare('INSERT INTO items VALUES (?,?,?,?,?,?,?)');
        $ins->execute(['0012345', 'Tea Powder 250g', 110, 104, 0, '2026-12-10 09:00:00', 1]);
        $ins->execute(['8901', 'Ponni Rice 1kg', 72, 68, null, null, 1]);
        $ins->execute(['9999', 'Old Soap', 10, 9, 1, null, 0]);
    }

    public function testBarcodeExactWithLeadingZeros(): void
    {
        $c = new SqlConnector($this->pdo, $this->map);
        $p = $c->findByBarcode('0012345', 1.0);
        $this->assertSame('Tea Powder 250g', $p->name);
        $this->assertSame('0', $p->stock);
        $this->assertNotNull($p->sourceAsOf);
        $this->assertNull($c->findByBarcode('12345', 1.0));
    }

    public function testNullStockStaysUnknown(): void
    {
        $this->assertNull((new SqlConnector($this->pdo, $this->map))->findByBarcode('8901', 1.0)->stock);
    }

    public function testInactiveRowsHidden(): void
    {
        $this->assertNull((new SqlConnector($this->pdo, $this->map))->findByBarcode('9999', 1.0));
    }

    public function testSearchGivesCandidatePool(): void
    {
        $r = (new SqlConnector($this->pdo, $this->map))->search('ponni rice', 8, 1.0);
        $this->assertSame('Ponni Rice 1kg', $r[0]->name);
    }

    public function testInjectionAttemptsAreInert(): void
    {
        $c = new SqlConnector($this->pdo, $this->map);
        $this->assertNull($c->findByBarcode("1' OR '1'='1", 1.0));
        $this->assertCount(0, $c->search("x%'; DROP TABLE items;--", 8, 1.0));
        $this->assertSame('3', (string) $this->pdo->query('SELECT COUNT(*) FROM items')->fetchColumn());
    }

    public function testBadIdentifierRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SqlConnector($this->pdo, ['table' => 'items; DROP TABLE items', 'barcode' => 'bc', 'name' => 'nm']);
    }

    public function testMissingTableBecomesSourceUnavailable(): void
    {
        $this->expectException(SourceUnavailableException::class);
        (new SqlConnector($this->pdo, ['table' => 'nope'] + $this->map))->findByBarcode('1', 1.0);
    }
}
