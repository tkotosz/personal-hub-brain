<?php

declare(strict_types=1);

namespace App\Application\ProcessCandidates\Component;

use App\Application\Intake\Intake;
use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use RuntimeException;

/**
 * The intake's passes over the waiting candidates, a hundred at a time, until none waits: one that
 * arrives while the intake works is taken too. Then up to a hundred old forgotten mails are
 * reduced to their reference.
 */
final readonly class Process
{
    private const int AT_A_TIME = 100;

    public function __construct(private Intake $intake)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(CandidatesToProcess $process): IntakeRun
    {
        $run = new IntakeRun();
        do {
            $pass = $this->intake->process(self::AT_A_TIME);
            $run = $run->and($pass);
        } while ($pass->in > 0);
        $this->intake->emptyForgottenMail(self::AT_A_TIME);

        return $run;
    }
}
