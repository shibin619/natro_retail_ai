<?php
namespace App\Import;

use App\Lookup\ProductData;

final class ImportReport
{
    /** @var ProductData[] */
    public array $products = [];
    /** @var array<int, array{row:int, message:string}> */
    public array $errors = [];
    /** @var array<int, array{row:int, message:string}> */
    public array $warnings = [];
    /** @var array<int, array{barcode:string, existing:string, incoming:string, data:array}> identity conflicts, NOT applied */
    public array $conflicts = [];
    public int $rowsRead = 0;
    /** @var array<int,string> */
    public array $unmappedHeaders = [];

    public function toArray(): array
    {
        return ['rowsRead' => $this->rowsRead, 'accepted' => count($this->products), 'errors' => $this->errors,
            'warnings' => $this->warnings,
            'conflicts' => array_map(static fn (array $c) => ['barcode' => $c['barcode'], 'existing' => $c['existing'], 'incoming' => $c['incoming']], $this->conflicts)];
    }
}
