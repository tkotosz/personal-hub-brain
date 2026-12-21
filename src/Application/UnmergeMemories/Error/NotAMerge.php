<?php

declare(strict_types=1);

namespace App\Application\UnmergeMemories\Error;

use App\Domain\Memory\Id;
use Turnout\Pipeline\DomainError;

/** The action is not a merge of two memories: undo it instead. */
final readonly class NotAMerge implements DomainError
{
    public function __construct(public Id $action)
    {
    }
}
