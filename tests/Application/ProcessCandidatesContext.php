<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of ProcessCandidates (features/process_candidates.feature): the intake's pass. */
final class ProcessCandidatesContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly Run $run)
    {
    }

    #[When('the intake processes the waiting candidates')]
    public function theIntakeProcesses(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ProcessCandidates::class, new CandidatesToProcess()));
    }
}
