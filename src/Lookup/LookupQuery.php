<?php
namespace App\Lookup;

final class LookupQuery
{
    public const BARCODE = 'barcode';
    public const TEXT = 'text';

    public function __construct(public readonly string $type, public readonly string $value)
    {
        if (!in_array($type, [self::BARCODE, self::TEXT], true)) {
            throw new \InvalidArgumentException('Unknown query type');
        }
    }
}
