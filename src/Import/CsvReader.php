<?php
namespace App\Import;

final class CsvReader implements TableReaderInterface
{
    public function rows(string $path): \Generator
    {
        $raw = file_get_contents($path);
        if ($raw === false) { throw new \RuntimeException('Cannot read file'); }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) { $raw = substr($raw, 3); }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            // Common for exports from older Windows billing software.
            $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($raw, "\n") ?: '';
        $delim = ',';
        $best = substr_count($first, ',');
        foreach ([';', "\t", '|'] as $d) {
            if (substr_count($first, $d) > $best) { $best = substr_count($first, $d); $delim = $d; }
        }
        $h = fopen('php://temp', 'r+');
        fwrite($h, $raw); rewind($h);
        while (($row = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($row === [null]) { continue; }   // blank line
            yield ['values' => array_map(static fn ($v) => (string) $v, $row), 'numeric' => [], 'formula' => []];
        }
        fclose($h);
    }
}
