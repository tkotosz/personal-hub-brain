<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextModel;
use App\Domain\Meaning\TextRole;
use App\Domain\Meaning\Vector;
use RuntimeException;

/**
 * A stand-in for the model inside the embedder: a text's vector is made from its hash, so the same
 * text in the same role always gives the same vector and a question differs from a passage. It
 * keeps the texts it was given, in order.
 */
final class TestTextModel implements TextModel
{
    public const string VERSION = 'test-model';

    /** @var list<string> every text embedded, in order */
    public array $texts = [];

    public function version(): string
    {
        return self::VERSION;
    }

    public function embed(TextRole $role, string $text): Embedding
    {
        $this->texts[] = $text;
        $values = array_map(
            static fn (string $byte): int => ord($byte) + 1,
            str_split(substr(hash('sha256', "{$role->value}:{$text}", true), 0, 8)),
        );
        $vector = Vector::from($values);

        return $vector instanceof Vector
            ? new Embedding(self::VERSION, $vector)
            : throw new RuntimeException('The stand-in model made no vector');
    }
}
