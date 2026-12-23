<?php
namespace App\Lookup;

/** Script-aware normalisation for English, Tamil and Malayalam text. */
final class TextNormalizer
{
    public static function normalize(string $s): string
    {
        if (class_exists(\Normalizer::class)) {
            $s = \Normalizer::normalize($s, \Normalizer::FORM_KC) ?: $s;
        }
        $s = mb_strtolower($s);
        $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $s) ?? $s;   // zero-width joiners vary by keyboard
        $s = preg_replace('/[^\p{L}\p{M}\p{N}\s]/u', ' ', $s) ?? $s;
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    /** @return string[] */
    public static function tokens(string $s): array
    {
        $n = self::normalize($s);
        return $n === '' ? [] : explode(' ', $n);
    }

    /** User-perceived characters (a Tamil/Malayalam syllable with its vowel sign is one). @return string[] */
    public static function graphemes(string $s): array
    {
        preg_match_all('/\X/u', $s, $m);
        return $m[0];
    }
}
