<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance;

use App\Application\SaveGuidance\Component\MakeGuidance;
use App\Application\SaveGuidance\Component\RecordGuidance;
use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * A core memory or a skill is saved: a new memory or a change of one, as one action. It waits for the
 * owner's approval; what was approved before stays in force until then.
 */
final readonly class SaveGuidance
{
    /**
     * @return Pipeline<
     *     GuidanceToSave,
     *     GuidanceSaved,
     *     InvalidValue|NotFound|MemoryIsDeleted|HasAnotherRole|SeveralNotes|SkillNameTaken|ChangedMeanwhile|BrokenPipe
     * >
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(GuidanceToSave::class, 'Save guidance')
            ->pipe(MakeGuidance::class)
            ->pipe(RecordGuidance::class);
    }
}
