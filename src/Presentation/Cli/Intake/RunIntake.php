<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Intake;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use RuntimeException;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The intake run over the waiting candidates, its summary told; a candidate that failed makes the command fail. */
final readonly class RunIntake
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(NoInput $input): Outcome
    {
        $run = $this->pipelines->run(ProcessCandidates::class, new CandidatesToProcess());
        if (!$run instanceof IntakeRun) {
            throw new RuntimeException('The intake could not run', 0, $run->exception);
        }

        return $run->failed() === 0
            ? Outcome::success($run->summary())
            : Outcome::failure("{$run->summary()}; the first: {$run->firstError}");
    }
}
