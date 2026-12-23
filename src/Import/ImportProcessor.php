<?php
namespace App\Import;

use App\Lookup\ProductData;
use App\Lookup\Similarity;
use App\Lookup\TextNormalizer;

/**
 * Validates rows into ProductData. Pure logic: no DB, no framework.
 * Field names are the ones in FIELDS; the mapping from a file's own headers is chosen by a person,
 * auto-detection only *suggests*, so no source field is invented.
 */
final class ImportProcessor
{
    public const FIELDS = ['barcode', 'name', 'mrp', 'sellingPrice', 'unit', 'stock', 'aliases'];
    public const MAX_ROWS = 50000;
    private const SYNONYMS = [
        'barcode' => ['barcode', 'bar code', 'ean', 'upc', 'item code', 'code'],
        'name' => ['name', 'product', 'product name', 'item', 'item name', 'description'],
        'mrp' => ['mrp', 'm.r.p', 'max retail price'],
        'sellingPrice' => ['selling price', 'sale price', 'price', 'rate', 'retail price', 'sp'],
        'unit' => ['unit', 'uom'],
        'stock' => ['stock', 'qty', 'quantity', 'on hand'],
        'aliases' => ['aliases', 'alias', 'other names', 'local name'],
    ];

    /** @return array<string,string> field => header, suggestions only */
    public static function suggestMapping(array $headers): array
    {
        $map = [];
        foreach ($headers as $h) {
            $n = TextNormalizer::normalize((string) $h);
            foreach (self::SYNONYMS as $field => $syn) {
                if (!isset($map[$field]) && in_array($n, $syn, true)) { $map[$field] = (string) $h; }
            }
        }
        return $map;
    }

    /**
     * @param \Iterable<array{values:string[],numeric:array,formula:array}> $rows first row = headers
     * @param array<string,string> $mapping field => header
     * @param callable(string):?string $existingName returns the current catalogue name for a barcode, or null
     */
    public function process(iterable $rows, array $mapping, callable $existingName, ?\DateTimeImmutable $asOf = null): ImportReport
    {
        $report = new ImportReport();
        $idx = null; $headers = []; $line = 0;
        $seen = [];

        foreach ($rows as $row) {
            $line++;
            if ($idx === null) {
                $headers = array_map(static fn ($h) => trim((string) $h), $row['values']);
                $idx = [];
                foreach ($mapping as $field => $header) {
                    $i = array_search($header, $headers, true);
                    if ($i === false) { throw new \InvalidArgumentException("Header '$header' not found in file"); }
                    $idx[$field] = $i;
                }
                if (!isset($idx['barcode'], $idx['name'])) { throw new \InvalidArgumentException('barcode and name must be mapped'); }
                $report->unmappedHeaders = array_values(array_diff($headers, array_values($mapping)));
                continue;
            }
            if (++$report->rowsRead > self::MAX_ROWS) { throw new \LengthException('File has more than '.self::MAX_ROWS.' rows'); }
            if (trim(implode('', $row['values'])) === '') { $report->rowsRead--; continue; }

            $cell = static fn (string $f) => isset($idx[$f]) ? trim((string) ($row['values'][$idx[$f]] ?? '')) : '';
            $err = static function (string $m) use ($report, $line) { $report->errors[] = ['row' => $line, 'message' => $m]; };

            foreach ($idx as $field => $i) {
                if (!empty($row['formula'][$i])) { $err("Column '{$headers[$i]}' contains a formula; export values only."); continue 2; }
            }

            $barcode = $cell('barcode');
            if (!preg_match('/^[A-Za-z0-9\-.]{1,64}$/', $barcode)) { $err('Barcode missing or has unsupported characters'); continue; }
            if (!empty($row['numeric'][$idx['barcode']]) && !str_contains($barcode, '.') && !str_contains(strtolower($barcode), 'e')) {
                $report->warnings[] = ['row' => $line, 'message' => "Barcode $barcode is stored as a number in Excel; leading zeros may have been lost. Format the column as Text."];
            }
            $name = $this->cleanText($cell('name'));
            if ($name === '') { $err('Name missing'); continue; }

            $money = [];
            foreach (['mrp', 'sellingPrice'] as $f) {
                $raw = $cell($f);
                if ($raw === '') { $money[$f] = null; continue; }
                $v = $this->money($raw);
                if ($v === null) { $err("$f '$raw' is not a valid non-negative amount"); continue 2; }
                $money[$f] = $v;
            }
            $stock = $cell('stock');
            if ($stock !== '' && !preg_match('/^-?\d+(\.\d+)?$/', $stock)) { $err("stock '$stock' is not a number"); continue; }

            $aliases = array_values(array_filter(array_map(fn ($a) => $this->cleanText($a), explode('|', $cell('aliases')))));
            $p = new ProductData($barcode, $name, $money['mrp'], $money['sellingPrice'], $cell('unit') ?: null, $stock === '' ? null : $stock, $asOf, $aliases);

            if (isset($seen[$barcode])) {
                if ($seen[$barcode]->name === $name) { $report->warnings[] = ['row' => $line, 'message' => "Duplicate row for barcode $barcode ignored"]; }
                else { $report->conflicts[] = ['barcode' => $barcode, 'existing' => $seen[$barcode]->name, 'incoming' => $name, 'data' => $p->toArray()]; }
                continue;
            }
            $existing = $existingName($barcode);
            if ($existing !== null && Similarity::score(TextNormalizer::normalize($existing), TextNormalizer::normalize($name)) < 0.5) {
                $report->conflicts[] = ['barcode' => $barcode, 'existing' => $existing, 'incoming' => $name, 'data' => $p->toArray()];   // same barcode, different product
                continue;
            }
            $seen[$barcode] = $p;
            $report->products[] = $p;
        }
        if ($idx === null) { throw new \InvalidArgumentException('File is empty'); }
        return $report;
    }

    /** Neutralise spreadsheet formula injection and control characters. */
    public function cleanText(string $s): string
    {
        $s = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@'], true)) { $s = "'".$s; }
        return mb_substr($s, 0, 255);
    }

    private function money(string $raw): ?string
    {
        $v = str_replace([',', '₹', 'Rs.', 'Rs', ' '], '', $raw);
        return preg_match('/^\d+(\.\d{1,4})?$/', $v) ? $v : null;
    }
}
