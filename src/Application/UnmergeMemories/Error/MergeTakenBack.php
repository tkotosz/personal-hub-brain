<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Error;

use App\Domain\Memory\Id;
use Turnout\Pipeline\DomainError;

/** The merge was taken back already (undone or unmerged): the memory merged away is back. */
final readonly class MergeTakenBack implements DomainError
{
    public function __construct(public Id $merge)
    {
    }
}
