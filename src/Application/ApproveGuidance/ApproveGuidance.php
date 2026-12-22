<?php

declare(strict_types=1);

namespace App\Application\ApproveGuidance;

use App\Application\ApproveGuidance\Component\Approve;
use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The owner puts a rule's or a skill's text in force: from now on the agents follow it. */
final readonly class ApproveGuidance
{
    /**
     * @return Pipeline<
     *     GuidanceToApprove,
     *     ListedGuidance,
     *     OnlyTheOwner|InvalidValue|NotFound|MemoryIsDeleted|TextChanged|SkillNameTaken|TooManyRules|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GuidanceToApprove::class, 'Approve guidance')
            ->pipe(Approve::class);
    }
}
