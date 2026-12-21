<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Outcome;
use LogicException;

/** The handler of each outcome that is carried out; a hold is not carried out, it waits for an answer. */
final readonly class Handlers
{
    public function __construct(
        private UpdateHandler $update,
        private MarkGoneHandler $markGone,
        private KeepHandler $keep,
        private ForgetHandler $forget,
    ) {
    }

    public function of(Outcome $outcome): Handler
    {
        return match ($outcome) {
            Outcome::Update => $this->update,
            Outcome::MarkGone => $this->markGone,
            Outcome::Keep => $this->keep,
            Outcome::Forget => $this->forget,
            Outcome::Hold => throw new LogicException('A hold is not carried out: it waits for an answer'),
        };
    }
}
