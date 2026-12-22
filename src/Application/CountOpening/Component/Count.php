<?php

declare(strict_types=1);

namespace App\Application\CountOpening\Component;

use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\Shared\CoreMemories;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * A small vote for the memory opened. A memory of the core gets none: it is opened because it was loaded,
 * so counting it would keep it there for ever.
 */
final readonly class Count
{
    public function __construct(
        private Memories $memories,
        private CoreMemories $core,
        private VoteBook $votes,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoryOpened $opened): OpeningSeen|InvalidValue|NotFound|MemoryIsDeleted
    {
        $memory = $this->memories->live($opened->by, $opened->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        if (
            !$opened->by->maker->isAgent()
            || $this->core->whyNot($memory) !== null
            || $this->core->now($opened->by->maker)->has($memory->ref)
        ) {
            return new OpeningSeen(false);
        }
        $this->votes->keep(Vote::opened($memory->ref, $opened->by->maker, $this->clock->now()));

        return new OpeningSeen(true);
    }
}
