<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextRole;
use App\Domain\Meaning\Vector;
use App\Domain\Memory\Words;
use RuntimeException;

/**
 * A stand-in embedder: a text's meaning is the meanings of its words. A scenario says which words
 * mean the same ("bike ride" and "kerékpározás"): they become one meaning; a word nobody said
 * anything about means only itself, and weighs little. Two texts sharing a meaning are near, two
 * sharing none are unrelated (distance 1). It keeps the passages it embedded, and can be down.
 */
final class TestEmbedder implements Embedder
{
    public const string MODEL = 'test-model';

    /** How much a word nobody gave a meaning weighs, against a meaning a scenario gave. */
    private const float UNSAID = 0.1;

    private const int DIMENSIONS = 768;

    public bool $down = false;

    /** @var list<string> every passage it embedded, in order */
    public array $passages = [];

    /** @var array<string, string> each word a scenario gave a meaning, folded: the meaning */
    private array $meanings = [];

    /** The words of both texts mean one thing. */
    public function same(string $one, string $other): void
    {
        $meaning = Words::of($one)[0] ?? throw new RuntimeException("\"{$one}\" has no words");
        foreach ([...Words::of($one), ...Words::of($other)] as $word) {
            $this->meanings[$word] = $meaning;
        }
    }

    public function embed(TextRole $role, array $texts): array
    {
        if ($this->down) {
            throw new EmbedderDown('The embedder did not answer: test');
        }
        if ($role === TextRole::Passage) {
            array_push($this->passages, ...$texts);
        }

        return array_map(fn (string $text): Embedding => new Embedding(self::MODEL, $this->vector($text)), $texts);
    }

    private function vector(string $text): Vector
    {
        $values = array_fill(0, self::DIMENSIONS, 0.0);
        foreach (Words::of($text) as $word) {
            $meaning = $this->meanings[$word] ?? null;
            $values[crc32($meaning ?? $word) % self::DIMENSIONS] += $meaning === null ? self::UNSAID : 1.0;
        }
        $vector = Vector::from(array_values($values));

        return $vector instanceof Vector ? $vector : throw new RuntimeException("\"{$text}\" has no words");
    }
}
