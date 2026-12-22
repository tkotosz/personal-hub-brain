<?php

declare(strict_types=1);

namespace App\Domain\Intake;

/**
 * What the intake does with a candidate, one handler each. Each belongs to a group for counting:
 * changes what the brain has (update, mark gone), new (keep, forget), waiting (hold).
 */
enum Outcome: string
{
    /** a memory already holds the record's reference: it follows the record */
    case Update = 'update';
    /** the service deleted the record: its reference on the memory is marked gone */
    case MarkGone = 'mark_gone';
    /** a new memory, holding the record's reference */
    case Keep = 'keep';
    /** not stored: the record still lives at its service */
    case Forget = 'forget';
    /** waiting for the owner or an agent to pick one of its choices */
    case Hold = 'hold';

    /** How a run's summary counts it ("30 updated, 3 kept"). */
    public function done(): string
    {
        return match ($this) {
            self::Update => 'updated',
            self::MarkGone => 'marked gone',
            self::Keep => 'kept',
            self::Forget => 'forgotten',
            self::Hold => 'held',
        };
    }
}
