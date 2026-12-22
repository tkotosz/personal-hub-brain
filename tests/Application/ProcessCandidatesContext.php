<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Intake\Intake;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of ProcessCandidates (features/process_candidates.feature): the intake's pass. */
final class ProcessCandidatesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly Intake $intake,
    ) {
    }

    /** What a rule added does, with a small page: the held candidates read a page at a time. */
    #[When('the intake settles the held candidates of :service, :page at a time')]
    public function theIntakeSettles(string $service, int $page): void
    {
        ($this->run)(fn (): mixed => $this->intake->settleHeld($service, max(1, $page)));
    }

    #[When('the intake processes the waiting candidates')]
    public function theIntakeProcesses(): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(ProcessCandidates::class, new CandidatesToProcess()));
    }
}
