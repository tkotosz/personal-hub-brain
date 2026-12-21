<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Outcome;

/**
 * What one pass of the intake did: how many candidates came in and how each ended, counted by
 * outcome (a failed one only as failed), and the first error.
 */
final readonly class IntakeRun
{
    /** @param array<string, int> $counts by outcome, and "failed" */
    public function __construct(public int $in = 0, public array $counts = [], public ?string $firstError = null)
    {
    }

    /** One more candidate, as the intake left it. */
    public function counted(Candidate $candidate): self
    {
        $failed = $candidate->state === CandidateState::Failed;
        $key = $failed ? 'failed' : $candidate->decision?->outcome->value ?? 'failed';

        return new self(
            $this->in + 1,
            [...$this->counts, $key => ($this->counts[$key] ?? 0) + 1],
            $this->firstError ?? ($failed ? $candidate->error : null),
        );
    }

    /** Two passes as one. */
    public function and(self $other): self
    {
        $counts = $this->counts;
        foreach ($other->counts as $key => $count) {
            $counts[$key] = ($counts[$key] ?? 0) + $count;
        }

        return new self($this->in + $other->in, $counts, $this->firstError ?? $other->firstError);
    }

    public function failed(): int
    {
        return $this->counts['failed'] ?? 0;
    }

    /** "12 in: 10 kept, 2 held"; "nothing waiting" when none came in. */
    public function summary(): string
    {
        if ($this->in === 0) {
            return 'nothing waiting';
        }
        $parts = [];
        foreach (Outcome::cases() as $outcome) {
            $count = $this->counts[$outcome->value] ?? 0;
            if ($count > 0) {
                $parts[] = "{$count} {$outcome->done()}";
            }
        }
        if ($this->failed() > 0) {
            $parts[] = "{$this->failed()} failed";
        }

        return "{$this->in} in: " . implode(', ', $parts);
    }
}
