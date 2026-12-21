<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Maker;

/** Who the intake's changes are made by: the system, for the decision's reasons, in the context of the proposal. */
final class IntakeBy
{
    private function __construct()
    {
    }

    public static function of(Candidate $candidate, Decision $decision): By
    {
        return new By(
            Maker::System,
            "proposal {$candidate->proposalId}",
            $decision->reasons === [] ? null : implode('; ', $decision->reasons),
        );
    }
}
