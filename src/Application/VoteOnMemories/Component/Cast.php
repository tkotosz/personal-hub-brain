<?php

declare(strict_types=1);

namespace App\Application\VoteOnMemories\Component;

use App\Application\Shared\CoreMemories;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Memories;
use App\Application\VoteOnMemories\Data\MemoryVote;
use App\Application\VoteOnMemories\Data\VoteCounted;
use App\Application\VoteOnMemories\Data\VoteRefused;
use App\Application\VoteOnMemories\Data\VotesCast;
use App\Application\VoteOnMemories\Data\VotesToCast;
use App\Application\VoteOnMemories\Error\CantBeInTheCore;
use App\Application\VoteOnMemories\Error\HasVotes;
use App\Application\VoteOnMemories\Error\NotAVoter;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use App\Domain\Voting\VotedMemory;
use App\Domain\Voting\VoteKind;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** Each vote kept or refused on its own, then the scores they made. */
final readonly class Cast
{
    public function __construct(
        private Memories $memories,
        private CoreMemories $core,
        private VoteBook $votes,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(VotesToCast $cast): VotesCast|NotAVoter|InvalidValue
    {
        if (!in_array($cast->by->maker, [Maker::Owner, Maker::Claude], true)) {
            return new NotAVoter();
        }
        if ($cast->votes === [] || count($cast->votes) > VotesToCast::MOST) {
            return new InvalidValue('votes', 'are not 1 to ' . VotesToCast::MOST);
        }
        $kept = [];
        $refused = [];
        foreach ($cast->votes as $index => $asked) {
            $vote = $this->vote($asked, $cast->by->maker);
            if ($vote instanceof Vote) {
                $this->votes->keep($vote);
                $kept[$vote->memory->asString()] = $vote->memory;
            } else {
                $refused[] = new VoteRefused($index, $vote);
            }
        }

        return new VotesCast($this->counted(array_values($kept)), $refused);
    }

    /** @throws RuntimeException the store is down */
    private function vote(
        MemoryVote $asked,
        Maker $by,
    ): Vote|InvalidValue|NotFound|MemoryIsDeleted|CantBeInTheCore|HasVotes {
        $memory = $this->memories->live($asked->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $unfit = $this->core->whyNot($memory);
        if ($unfit !== null) {
            return new CantBeInTheCore($memory->ref, $unfit);
        }
        $now = $this->clock->now();
        if ($asked->starting === null) {
            return Vote::cast($memory->ref, $by, $asked->up, $asked->reason, $now);
        }
        if (!$asked->up) {
            return new InvalidValue('starting', 'goes with a vote up only');
        }

        return $this->isVotedOn($memory->ref)
            ? new HasVotes($memory->ref)
            : Vote::starting($memory->ref, $by, $asked->starting, $asked->reason, $now);
    }

    /**
     * Whether anyone voted on it: an opening alone is no opinion.
     *
     * @throws RuntimeException the store is down
     */
    private function isVotedOn(MemoryRef $memory): bool
    {
        return array_any(
            $this->votes->since(Vote::countingSince($this->clock->now())),
            static fn (Vote $vote): bool => $vote->memory->equals($memory) && $vote->kind !== VoteKind::Opened,
        );
    }

    /**
     * @param list<MemoryRef> $memories
     * @return list<VoteCounted>
     * @throws RuntimeException the store is down
     */
    private function counted(array $memories): array
    {
        $core = $this->core->now();
        $scores = [];
        foreach (VotedMemory::ranked($this->votes->since(Vote::countingSince($core->at)), $core->at) as $voted) {
            $scores[$voted->memory->asString()] = $voted->score;
        }

        return array_map(
            static fn (MemoryRef $memory): VoteCounted
                => new VoteCounted($memory, $scores[$memory->asString()] ?? 0.0, $core->has($memory)),
            $memories,
        );
    }
}
