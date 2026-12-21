<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\Memory\InvalidValue;

/**
 * A text's meaning as the model gives it: numbers, of unit length (every vector the model makes is
 * normalized), compared by cosine distance: 0 for the same direction, 1 for unrelated, 2 opposite.
 */
final readonly class Vector
{
    /** @param non-empty-list<float> $values */
    private function __construct(public array $values)
    {
    }

    /**
     * The numbers made a vector of unit length; none, a number that is not finite, or only zeros
     * are refused.
     *
     * @param list<float|int> $values
     */
    public static function from(array $values): self|InvalidValue
    {
        if ($values === []) {
            return new InvalidValue('vector', 'has no numbers');
        }
        $squares = 0.0;
        foreach ($values as $value) {
            if (!is_finite((float) $value)) {
                return new InvalidValue('vector', 'holds a number that is not finite');
            }
            $squares += $value * $value;
        }
        if ($squares === 0.0) {
            return new InvalidValue('vector', 'is all zeros: it points nowhere');
        }
        $length = sqrt($squares);

        return new self(array_map(static fn (float|int $value): float => $value / $length, $values));
    }

    /** How many numbers it has (the model's dimensions). */
    public function dimensions(): int
    {
        return count($this->values);
    }

    /** The cosine distance to another vector of the same model: 1 − their dot product. */
    public function distanceTo(self $other): float
    {
        $dot = 0.0;
        foreach ($this->values as $i => $value) {
            $dot += $value * ($other->values[$i] ?? 0.0);
        }

        return 1.0 - $dot;
    }

    public function equals(self $other): bool
    {
        return $this->values === $other->values;
    }
}
