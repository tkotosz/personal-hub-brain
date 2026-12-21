<?php

declare(strict_types=1);

namespace App\Application\RemoveAlias;

use App\Application\RemoveAlias\Component\RecordRemoval;
use App\Application\RemoveAlias\Component\Remove;
use App\Application\RemoveAlias\Data\AliasToRemove;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** An alias is removed; the result names the memory it was on. */
final readonly class RemoveAlias
{
    /** @return Pipeline<AliasToRemove, Recorded, InvalidValue|NotFound|MemoryIsDeleted|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AliasToRemove::class, 'Remove an alias')
            ->pipe(Remove::class)
            ->pipe(RecordRemoval::class);
    }
}
