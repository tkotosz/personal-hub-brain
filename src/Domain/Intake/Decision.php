<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\MemoryRef;

/**
 * What the intake decided for a candidate: the outcome, the memory it acts on (for update and mark
 * gone), and the reasons ("already holds hub://activities/123"). A hold says why it is held and
 * carries its choices, each a complete decision, the first being the suggestion.
 */
final readonly class Decision
{
    /**
     * @param list<string> $reasons
     * @param list<Decision> $choices
     */
    private function __construct(
        public Outcome $outcome,
        public ?MemoryRef $target,
        public array $reasons,
        public ?string $heldBecause,
        public array $choices,
    ) {
    }

    /** @param list<string> $reasons */
    public static function update(MemoryRef $memory, array $reasons): self
    {
        return new self(Outcome::Update, $memory, $reasons, null, []);
    }

    /** @param list<string> $reasons */
    public static function markGone(MemoryRef $memory, array $reasons): self
    {
        return new self(Outcome::MarkGone, $memory, $reasons, null, []);
    }

    /** @param list<string> $reasons */
    public static function keep(array $reasons): self
    {
        return new self(Outcome::Keep, null, $reasons, null, []);
    }

    /** @param list<string> $reasons */
    public static function forget(array $reasons): self
    {
        return new self(Outcome::Forget, null, $reasons, null, []);
    }

    /** @param non-empty-list<Decision> $choices */
    public static function hold(string $because, array $choices): self
    {
        return new self(Outcome::Hold, null, [$because], $because, $choices);
    }

    /** This decision with one more reason ("picked by the owner"). */
    public function because(string $reason): self
    {
        return new self(
            $this->outcome,
            $this->target,
            [...$this->reasons, $reason],
            $this->heldBecause,
            $this->choices,
        );
    }

    /** @return array<string, mixed> */
    public function toJson(): array
    {
        return [
            'outcome' => $this->outcome->value,
            'target' => $this->target?->asString(),
            'reasons' => $this->reasons,
            'held_because' => $this->heldBecause,
            'choices' => array_map(static fn (self $choice): array => $choice->toJson(), $this->choices),
        ];
    }

    /** @param array<mixed> $json */
    public static function fromJson(array $json): self|InvalidValue
    {
        $outcome = Outcome::tryFrom(is_string($json['outcome'] ?? null) ? $json['outcome'] : '');
        if ($outcome === null) {
            return new InvalidValue('decision', 'has no outcome');
        }
        $target = is_string($json['target'] ?? null) ? MemoryRef::from($json['target'], 'decision') : null;
        if ($target instanceof InvalidValue) {
            return $target;
        }
        $choices = [];
        foreach (is_array($json['choices'] ?? null) ? $json['choices'] : [] as $choice) {
            $choice = is_array($choice)
                ? self::fromJson($choice)
                : new InvalidValue('decision', 'has a choice that is not one');
            if ($choice instanceof InvalidValue) {
                return $choice;
            }
            $choices[] = $choice;
        }
        $reasons = array_values(array_filter(
            is_array($json['reasons'] ?? null) ? $json['reasons'] : [],
            is_string(...),
        ));
        $heldBecause = is_string($json['held_because'] ?? null) ? $json['held_because'] : null;

        return new self($outcome, $target, $reasons, $heldBecause, $choices);
    }
}
