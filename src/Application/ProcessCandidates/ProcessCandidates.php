<?php

declare(strict_types=1);

namespace App\Application\ProcessCandidates;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\Component\Process;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The waiting candidates are decided and carried out by the intake, oldest first (`brain:intake` runs it). */
final readonly class ProcessCandidates
{
    /** @return Pipeline<CandidatesToProcess, IntakeRun, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(CandidatesToProcess::class, 'Process candidates')
            ->pipe(Process::class);
    }
}
