<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Moment;
use DateTimeImmutable;

/**
 * Where a candidate stands in the review pile's order (when it arrived, then its id): a page of the
 * pile goes on after a position, so a candidate answered meanwhile moves no later page.
 */
final readonly class HeldPosition
{
    public function __construct(public DateTimeImmutable $arrivedAt, public Id $id)
    {
    }

    public static function of(Candidate $candidate): self
    {
        return new self($candidate->arrivedAt, $candidate->id);
    }

    /** The position as text, to be read back with `from()`: "<arrival>|<candidate id>". */
    public function asString(): string
    {
        return Moment::write($this->arrivedAt) . '|' . $this->id->asString();
    }

    public static function from(string $text, string $field): self|InvalidValue
    {
        $parts = explode('|', $text);
        if (count($parts) !== 2) {
            return new InvalidValue($field, 'is not a position in the review pile');
        }
        $arrivedAt = Moment::read($parts[0], $field);
        $id = Id::from($parts[1]);
        if ($arrivedAt instanceof InvalidValue || $id instanceof InvalidValue) {
            return new InvalidValue($field, 'is not a position in the review pile');
        }

        return new self($arrivedAt, $id);
    }
}
