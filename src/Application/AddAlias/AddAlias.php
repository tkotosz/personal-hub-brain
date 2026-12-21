<?php

declare(strict_types=1);

namespace App\Application\AddAlias;

use App\Application\AddAlias\Component\MakeAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddAlias\Error\AliasTaken;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** A memory gets another name of the brain's own. */
final readonly class AddAlias
{
    /** @return Pipeline<AliasToAdd, Recorded, InvalidValue|NotFound|MemoryIsDeleted|AliasTaken|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AliasToAdd::class, 'Add an alias')
            ->pipe(MakeAlias::class)
            ->pipe(RecordItem::class);
    }
}
