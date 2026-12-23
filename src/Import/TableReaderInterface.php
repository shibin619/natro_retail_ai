<?php
namespace App\Import;

interface TableReaderInterface
{
    /**
     * Yields rows. The first row is the header row.
     * @return \Generator<int, array{values: string[], numeric: array<int,bool>, formula: array<int,bool>}>
     */
    public function rows(string $path): \Generator;
}
