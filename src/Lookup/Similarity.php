<?php
namespace App\Lookup;

final class Similarity
{
    /** 1.0 = identical, 0.0 = nothing shared. Edit distance over graphemes, not bytes. */
    public static function score(string $a, string $b): float
    {
        $x = TextNormalizer::graphemes($a);
        $y = TextNormalizer::graphemes($b);
        $max = max(count($x), count($y));
        if ($max === 0) { return 1.0; }
        return 1.0 - self::distance($x, $y) / $max;
    }

    private static function distance(array $x, array $y): int
    {
        $n = count($x); $m = count($y);
        if ($n === 0) { return $m; }
        if ($m === 0) { return $n; }
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $cost = $x[$i - 1] === $y[$j - 1] ? 0 : 1;
                $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + $cost);
            }
            $prev = $cur;
        }
        return $prev[$m];
    }
}
