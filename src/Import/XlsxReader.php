<?php
namespace App\Import;

/** Minimal read-only XLSX reader (first sheet). Never evaluates formulas; flags them instead. */
final class XlsxReader implements TableReaderInterface
{
    private const MAX_XML_BYTES = 40_000_000;   // zip-bomb guard

    public function rows(string $path): \Generator
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) { throw new \RuntimeException('Not a valid XLSX file'); }
        $shared = $this->sharedStrings($zip);
        $sheetName = $this->firstSheetPath($zip);
        $stat = $zip->statName($sheetName);
        if ($stat === false || $stat['size'] > self::MAX_XML_BYTES) { throw new \RuntimeException('Sheet missing or too large'); }
        $xml = $zip->getFromName($sheetName);
        $zip->close();

        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string((string) $xml, 'SimpleXMLElement', LIBXML_NONET);
        libxml_use_internal_errors($prev);
        if ($doc === false) { throw new \RuntimeException('Sheet XML is invalid'); }

        foreach ($doc->sheetData->row ?? [] as $row) {
            $values = []; $numeric = []; $formula = [];
            foreach ($row->c as $c) {
                $col = $this->colIndex((string) $c['r']);
                $t = (string) $c['t'];
                if ($t === 's') { $v = $shared[(int) $c->v] ?? ''; }
                elseif ($t === 'inlineStr') { $v = (string) $c->is->t; }
                else {
                    $v = (string) $c->v;
                    if ($t === '' || $t === 'n') { $numeric[$col] = true; }
                }
                if (isset($c->f)) { $formula[$col] = true; }
                $values[$col] = $v;
            }
            if ($values === []) { continue; }
            $max = max(array_keys($values));
            $filled = [];
            for ($i = 0; $i <= $max; $i++) { $filled[$i] = $values[$i] ?? ''; }
            yield ['values' => $filled, 'numeric' => $numeric, 'formula' => $formula];
        }
    }

    /** @return string[] */
    private function sharedStrings(\ZipArchive $zip): array
    {
        $x = $zip->getFromName('xl/sharedStrings.xml');
        if ($x === false) { return []; }
        $doc = simplexml_load_string($x, 'SimpleXMLElement', LIBXML_NONET);
        $out = [];
        foreach ($doc->si ?? [] as $si) {
            $s = '';
            if (isset($si->t)) { $s = (string) $si->t; }
            else { foreach ($si->r as $r) { $s .= (string) $r->t; } }
            $out[] = $s;
        }
        return $out;
    }

    private function firstSheetPath(\ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb !== false && $rels !== false) {
            $w = simplexml_load_string($wb, 'SimpleXMLElement', LIBXML_NONET);
            $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheet = $w->sheets->sheet[0] ?? null;
            if ($sheet !== null) {
                $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach (simplexml_load_string($rels, 'SimpleXMLElement', LIBXML_NONET)->Relationship as $r) {
                    if ((string) $r['Id'] === $rid) {
                        $t = (string) $r['Target'];
                        return str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/'.$t;   // Excel writes relative, others absolute
                    }
                }
            }
        }
        return 'xl/worksheets/sheet1.xml';
    }

    private function colIndex(string $ref): int
    {
        preg_match('/^([A-Z]+)/', $ref, $m);
        $n = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) { $n = $n * 26 + (ord($ch) - 64); }
        return $n - 1;
    }
}
