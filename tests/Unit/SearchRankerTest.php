<?php
namespace App\Tests\Unit;

use App\Lookup\ProductData;
use App\Lookup\SearchRanker;
use App\Lookup\Similarity;
use App\Lookup\TextNormalizer;
use PHPUnit\Framework\TestCase;

final class SearchRankerTest extends TestCase
{
    private function items(): array
    {
        $mk = fn (string $bc, string $name, array $al) => ['product' => new ProductData($bc, $name, '1', '1', null, null, null, $al), 'fetchedAt' => null];
        return [
            $mk('1', 'Ponni Rice 1kg', ['ponni arisi', 'பொன்னி அரிசி', 'പൊന്നി അരി']),
            $mk('2', 'Basmati Rice 1kg', ['basmati arisi']),
            $mk('3', 'Toor Dal 1kg', ['thuvaram paruppu', 'துவரம் பருப்பு']),
        ];
    }

    public function testExactAliasInTamil(): void
    {
        $r = (new SearchRanker())->rank('பொன்னி அரிசி', $this->items());
        $this->assertSame('1', $r[0]['product']->barcode);
        $this->assertSame(1.0, $r[0]['score']);
    }

    public function testMalayalamAlias(): void
    {
        $r = (new SearchRanker())->rank('പൊന്നി', $this->items());
        $this->assertSame('1', $r[0]['product']->barcode);
    }

    public function testEnglishTypoStillFinds(): void
    {
        $r = (new SearchRanker())->rank('ponni risce', $this->items());
        $this->assertSame('1', $r[0]['product']->barcode);
    }

    public function testNoMatchReturnsNothing(): void
    {
        $this->assertSame([], (new SearchRanker())->rank('zzzzqqq', $this->items()));
    }

    public function testAmbiguousQueryIsNotAutoSelected(): void
    {
        $ranker = new SearchRanker();
        $r = $ranker->rank('rice', $this->items());
        $this->assertSame(2, count($r));
        $this->assertSame(false, $ranker->canAutoSelect($r));
    }

    public function testClearWinnerIsAutoSelected(): void
    {
        $ranker = new SearchRanker();
        $this->assertSame(true, $ranker->canAutoSelect($ranker->rank('thuvaram paruppu', $this->items())));
    }

    public function testGraphemesNotBytes(): void
    {
        $this->assertSame(1.0, Similarity::score('அரிசி', 'அரிசி'));
        $this->assertSame(3, count(TextNormalizer::graphemes('அரிசி')));   // அ + ரி + சி
    }

    public function testNormalizerStripsZeroWidthAndCase(): void
    {
        $this->assertSame('ponni rice', TextNormalizer::normalize("  PONNI\u{200C} Rice! "));
    }
}
