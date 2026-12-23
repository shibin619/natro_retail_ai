<?php
namespace App\Connector;

use App\Lookup\ConnectorInterface;
use App\Lookup\ProductData;
use App\Lookup\SourceUnavailableException;

/**
 * Sample source for demos and pilot rehearsal. Data below is fictional sample data, not a real shop's.
 * Create the file named by $outageFlag to simulate the live source being unreachable.
 */
final class DemoConnector implements ConnectorInterface
{
    public function __construct(private readonly string $outageFlag) {}

    /** @return ProductData[] */
    private function catalogue(): array
    {
        $t = new \DateTimeImmutable();
        return [
            new ProductData('8901234500011', 'Ponni Rice 1kg', '72.00', '68.00', 'pack', '40', $t, ['ponni arisi', 'பொன்னி அரிசி', 'പൊന്നി അരി']),
            new ProductData('8901234500028', 'Toor Dal 1kg', '165.00', '158.00', 'pack', '12', $t, ['thuvaram paruppu', 'துவரம் பருப்பு', 'തുവരപ്പരിപ്പ്']),
            new ProductData('8901234500035', 'Sunflower Oil 1L', '140.00', '132.00', 'bottle', null, $t, ['sunflower oil', 'சூரியகாந்தி எண்ணெய்']),
            new ProductData('0012345', 'Tea Powder 250g', '110.00', '104.00', 'pack', '0', $t, ['chai thool', 'தேயிலை']),
        ];
    }

    private function guard(): void
    {
        if (is_file($this->outageFlag)) {
            throw new SourceUnavailableException('Simulated outage');
        }
    }

    public function findByBarcode(string $barcode, float $timeoutSeconds): ?ProductData
    {
        $this->guard();
        foreach ($this->catalogue() as $p) {
            if ($p->barcode === $barcode) { return $p; }   // exact, string compare: leading zeros matter
        }
        return null;
    }

    public function search(string $text, int $limit, float $timeoutSeconds): array
    {
        $this->guard();
        // Behaves like a source that returns a candidate pool; ranking happens in SearchRanker.
        return $this->catalogue();
    }
}
