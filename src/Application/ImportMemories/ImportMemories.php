<?php

declare(strict_types=1);

namespace App\Application\ImportMemories;

use App\Application\ImportMemories\Component\CheckNothingTaken;
use App\Application\ImportMemories\Component\CheckPointedMemoriesThere;
use App\Application\ImportMemories\Component\ReadRows;
use App\Application\ImportMemories\Component\RecordImport;
use App\Application\ImportMemories\Data\Imported;
use App\Application\ImportMemories\Data\RowsToImport;
use App\Application\ImportMemories\Error\AlreadyTaken;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * Memories brought in from elsewhere exactly as they were (ids, makers and times kept): every row
 * read, nothing already taken, every memory pointed at there (in the import or the store), then
 * all of it recorded as one action of whoever imports. A dry run stops before recording.
 */
final readonly class ImportMemories
{
    /** @return Pipeline<RowsToImport, Imported, InvalidValue|AlreadyTaken|NotFound|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RowsToImport::class, 'Import memories')
            ->pipe(ReadRows::class)
            ->pipe(CheckNothingTaken::class)
            ->pipe(CheckPointedMemoriesThere::class)
            ->pipe(RecordImport::class);
    }
}
