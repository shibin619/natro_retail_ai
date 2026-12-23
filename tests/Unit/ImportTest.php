<?php
namespace App\Tests\Unit;

use App\Import\CsvReader;
use App\Import\ImportProcessor;
use App\Import\XlsxReader;
use PHPUnit\Framework\TestCase;

final class ImportTest extends TestCase
{
    private function tmp(string $content, string $ext = 'csv'): string
    {
        $p = tempnam(sys_get_temp_dir(), 'imp').'.'.$ext;
        file_put_contents($p, $content);
        return $p;
    }

    private function map(): array
    {
        return ['barcode' => 'Barcode', 'name' => 'Name', 'sellingPrice' => 'Price', 'mrp' => 'MRP', 'stock' => 'Qty', 'aliases' => 'Alias'];
    }

    private function run(string $path, ?callable $existing = null, bool $xlsx = false)
    {
        $reader = $xlsx ? new XlsxReader() : new CsvReader();
        return (new ImportProcessor())->process($reader->rows($path), $this->map(), $existing ?? fn () => null);
    }

    public function testCsvHappyPathKeepsLeadingZerosAndAliases(): void
    {
        $csv = "\xEF\xBB\xBFBarcode,Name,Price,MRP,Qty,Alias\n0012345,Tea Powder,104.00,110,0,chai|தேயிலை\n8901,Rice,\"1,068.50\",,,\n";
        $r = $this->run($this->tmp($csv));
        $this->assertCount(2, $r->products);
        $this->assertSame('0012345', $r->products[0]->barcode);
        $this->assertSame('0', $r->products[0]->stock);
        $this->assertSame(['chai', 'தேயிலை'], $r->products[0]->aliases);
        $this->assertSame('1068.50', $r->products[1]->sellingPrice);
        $this->assertCount(0, $r->errors);
    }

    public function testSemicolonDelimiterAndWindowsEncoding(): void
    {
        $csv = mb_convert_encoding("Barcode;Name;Price;MRP;Qty;Alias\n55;Caf\u{e9} Mix;10;;;\n", 'Windows-1252', 'UTF-8');
        $r = $this->run($this->tmp($csv));
        $this->assertSame("Caf\u{e9} Mix", $r->products[0]->name);
    }

    public function testBadRowsReportedNotGuessed(): void
    {
        $csv = "Barcode,Name,Price,MRP,Qty,Alias\n,NoCode,1,,,\n1,,1,,,\n2,Bad Price,abc,,,\n3,Neg,-5,,,\n4,Ok,5,,,\n";
        $r = $this->run($this->tmp($csv));
        $this->assertCount(1, $r->products);
        $this->assertCount(4, $r->errors);
    }

    public function testFormulaInjectionNeutralised(): void
    {
        $csv = "Barcode,Name,Price,MRP,Qty,Alias\n1,=HYPERLINK(\"http://x\"),5,,,\n";
        $r = $this->run($this->tmp($csv));
        $this->assertSame("'=HYPERLINK(\"http://x\")", $r->products[0]->name);
    }

    public function testDuplicateAndConflicts(): void
    {
        $csv = "Barcode,Name,Price,MRP,Qty,Alias\n1,Rice,5,,,\n1,Rice,5,,,\n1,Soap,5,,,\n2,Tea Powder,5,,,\n";
        $r = $this->run($this->tmp($csv), fn ($b) => $b === '2' ? 'Washing Soap Bar' : null);
        $this->assertCount(1, $r->products);          // only first '1'
        $this->assertCount(2, $r->conflicts);         // in-file conflict + existing-catalogue conflict
        $this->assertCount(1, $r->warnings);          // identical duplicate
    }

    public function testMissingMappedHeaderFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->run($this->tmp("A,B\n1,2\n"));
    }

    public function testSuggestMappingOnlySuggests(): void
    {
        $m = ImportProcessor::suggestMapping(['Item Code', 'Item Name', 'Rate', 'Weird']);
        $this->assertSame('Item Code', $m['barcode']);
        $this->assertSame('Rate', $m['sellingPrice']);
        $this->assertSame(false, isset($m['mrp']));
    }

    private function xlsx(array $rows): string
    {
        $p = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $z = new \ZipArchive(); $z->open($p, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $sheet = '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $ri => $row) {
            $sheet .= '<row r="'.($ri + 1).'">';
            foreach ($row as $ci => $c) {
                $ref = chr(65 + $ci).($ri + 1);
                if (is_array($c) && isset($c['f'])) { $sheet .= "<c r=\"$ref\"><f>{$c['f']}</f><v>{$c['v']}</v></c>"; }
                elseif (is_int($c) || is_float($c)) { $sheet .= "<c r=\"$ref\"><v>$c</v></c>"; }
                else { $sheet .= "<c r=\"$ref\" t=\"inlineStr\"><is><t>".htmlspecialchars((string) $c)."</t></is></c>"; }
            }
            $sheet .= '</row>';
        }
        $z->addFromString('xl/worksheets/sheet1.xml', $sheet.'</sheetData></worksheet>');
        $z->close();
        return $p;
    }

    public function testXlsxTextBarcodeOkNumericBarcodeWarned(): void
    {
        $p = $this->xlsx([['Barcode', 'Name', 'Price', 'MRP', 'Qty', 'Alias'], ['0012345', 'Tea', 104, 110, 0, ''], [8901234500011, 'Rice', 68, 72, 4, '']]);
        $r = $this->run($p, null, true);
        $this->assertCount(2, $r->products);
        $this->assertSame('0012345', $r->products[0]->barcode);
        $this->assertCount(1, $r->warnings);   // only the numeric-typed barcode is flagged
    }

    public function testXlsxFormulaCellRejected(): void
    {
        $p = $this->xlsx([['Barcode', 'Name', 'Price', 'MRP', 'Qty', 'Alias'], ['1', 'Tea', ['f' => 'A1*2', 'v' => 10], 0, 0, '']]);
        $r = $this->run($p, null, true);
        $this->assertCount(0, $r->products);
        $this->assertCount(1, $r->errors);
    }
}
