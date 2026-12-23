<?php
namespace App\Lookup;

/** Read-only source connector. Implementations must never write to the source. */
interface ConnectorInterface
{
    /** @throws SourceUnavailableException when the source cannot answer in time */
    public function findByBarcode(string $barcode, float $timeoutSeconds): ?ProductData;

    /**
     * @return ProductData[]
     * @throws SourceUnavailableException
     */
    public function search(string $text, int $limit, float $timeoutSeconds): array;
}
