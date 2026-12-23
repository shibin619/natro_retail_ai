<?php
namespace App\Lookup;

/** Owner-approved alternative names (e.g. Tamil/Malayalam words) pointing at a barcode. */
interface AliasResolverInterface
{
    /** @return string[] barcodes whose approved alias equals the normalised text */
    public function barcodesFor(int $tenantId, string $text): array;
}
