<?php
namespace App\Connector;

use App\Lookup\ConnectorInterface;
use App\Lookup\ProductData;
use App\Lookup\SourceUnavailableException;
use App\Lookup\TextNormalizer;

/**
 * Read-only connector for a product table in the shop's own database.
 * Nobody supplies SQL: queries are built here from a fixed template, and table/column names must be plain
 * identifiers chosen by a developer in the mapping. Only SELECT is ever issued.
 *
 * mapping: {table, barcode, name, mrp?, sellingPrice?, unit?, stock?, updatedAt?, activeFlag?}
 * Every mapped column is something a developer confirmed exists in the source; none are guessed.
 */
final class SqlConnector implements ConnectorInterface
{
    private const IDENT = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/';

    private array $m;

    public function __construct(private readonly \PDO $pdo, array $mapping)
    {
        foreach (['table', 'barcode', 'name'] as $required) {
            if (empty($mapping[$required])) { throw new \InvalidArgumentException("mapping.$required is required"); }
        }
        foreach ($mapping as $k => $v) {
            if ($v !== null && $v !== '' && !preg_match(self::IDENT, (string) $v)) { throw new \InvalidArgumentException("mapping.$k is not a plain identifier"); }
        }
        $this->m = $mapping;
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_EMULATE_PREPARES, false);
        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $this->pdo->exec('SET SESSION TRANSACTION READ ONLY');   // the server itself refuses writes
        }
    }

    public function findByBarcode(string $barcode, float $timeoutSeconds): ?ProductData
    {
        $rows = $this->query('WHERE '.$this->q('barcode').' = :b LIMIT 5', [':b' => $barcode], $timeoutSeconds);
        foreach ($rows as $row) {
            if ((string) $row[$this->m['barcode']] === $barcode) { return $this->map($row); }   // exact: collation-insensitive matches are rejected here
        }
        return null;
    }

    public function search(string $text, int $limit, float $timeoutSeconds): array
    {
        $tokens = array_slice(TextNormalizer::tokens($text), 0, 4);
        if (!$tokens) { return []; }
        $where = []; $params = [];
        foreach ($tokens as $i => $t) {
            $where[] = $this->q('name').' LIKE :t'.$i.' ESCAPE \'\\\'';
            $params[':t'.$i] = '%'.addcslashes($t, '%_\\').'%';
        }
        // OR across tokens gives the ranker a candidate pool that tolerates one misspelt word.
        $rows = $this->query('WHERE ('.implode(' OR ', $where).') LIMIT '.max(10, $limit * 6), $params, $timeoutSeconds);
        return array_map(fn (array $r) => $this->map($r), $rows);
    }

    private function query(string $tail, array $params, float $timeout): array
    {
        try {
            if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $this->pdo->exec('SET SESSION max_execution_time = '.(int) max(200, $timeout * 1000));
            }
            $cols = [];
            foreach (['barcode', 'name', 'mrp', 'sellingPrice', 'unit', 'stock', 'updatedAt'] as $k) {
                if (!empty($this->m[$k])) { $cols[] = $this->q($k); }
            }
            $active = !empty($this->m['activeFlag']) ? ' AND '.$this->q('activeFlag').' = 1' : '';
            $sql = 'SELECT '.implode(', ', $cols).' FROM '.$this->ident($this->m['table']).' '.$this->withActive($tail, $active);
            $st = $this->pdo->prepare($sql);
            $st->execute($params);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw new SourceUnavailableException('Source database unavailable', 0, $e);
        }
    }

    private function withActive(string $tail, string $active): string
    {
        if ($active === '') { return $tail; }
        return preg_replace('/ LIMIT /', $active.' LIMIT ', $tail, 1);
    }

    private function map(array $r): ProductData
    {
        $get = fn (string $k) => !empty($this->m[$k]) && array_key_exists($this->m[$k], $r) && $r[$this->m[$k]] !== null ? (string) $r[$this->m[$k]] : null;
        $asOf = null;
        if ($v = $get('updatedAt')) { try { $asOf = new \DateTimeImmutable($v); } catch (\Exception) {} }
        return new ProductData((string) $r[$this->m['barcode']], (string) $r[$this->m['name']], $get('mrp'), $get('sellingPrice'), $get('unit'), $get('stock'), $asOf);
    }

    private function q(string $key): string { return $this->ident($this->m[$key]); }
    private function ident(string $name): string
    {
        $quote = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`' : '"';
        return $quote.$name.$quote;
    }
}
