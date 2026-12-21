<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use Transliterator;

use function Safe\preg_split;

/** Words as search compares them: lower case, without accents ("Vízóra" is "vizora"). */
final class Words
{
    private function __construct()
    {
    }

    /** Lower case without accents; text that is not UTF-8 lowered byte by byte. */
    public static function folded(string $text): string
    {
        $folded = Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC; Lower()')?->transliterate($text);

        return is_string($folded) ? $folded : strtolower($text);
    }

    /**
     * The words of a text, folded, each once, in order.
     *
     * @return list<string>
     */
    public static function of(string $text): array
    {
        $words = preg_split('/[^\\p{L}\\p{N}]+/u', self::folded($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($words));
    }
}
