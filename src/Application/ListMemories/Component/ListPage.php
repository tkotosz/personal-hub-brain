<?php

declare(strict_types=1);

namespace App\Application\ListMemories\Component;

use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\ListOrder;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use App\Domain\Voting\VotedMemory;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** A page of a mind's memories the reader reaches: 20 unless asked, at most 100, going on after the memory given. */
final readonly class ListPage
{
    public const int USUAL = 20;
    public const int MOST = 100;

    public function __construct(private MemoryList $list, private VoteBook $votes, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoriesToList $asked): MemoryPage|InvalidValue
    {
        $filters = self::filters($asked);
        if ($filters instanceof InvalidValue) {
            return $filters;
        }
        $order = ListOrder::tryFrom($asked->order);
        if ($order === null) {
            return new InvalidValue('order', "\"{$asked->order}\" is not latest or score");
        }
        $first = $asked->first ?? self::USUAL;
        if ($first < 1) {
            return new InvalidValue('first', 'must be at least 1');
        }
        $after = $asked->after === null ? null : Id::from($asked->after);
        if ($after instanceof InvalidValue) {
            return new InvalidValue('after', 'is not the id of a memory');
        }

        return $this->list->page(
            $filters,
            $order,
            $this->scores($filters->mind),
            $asked->reader->minds(),
            min($first, self::MOST),
            $after,
        );
    }

    /**
     * What the votes on the mind's memories count together now.
     *
     * @return array<string, float> by the memory's id
     * @throws RuntimeException the store is down
     */
    private function scores(Mind $mind): array
    {
        $now = $this->clock->now();
        $scores = [];
        foreach (VotedMemory::ranked($this->votes->since(Vote::countingSince($now)), $now) as $voted) {
            if ($voted->memory->mind === $mind) {
                $scores[$voted->memory->id->asString()] = $voted->score;
            }
        }

        return $scores;
    }

    private static function filters(MemoriesToList $asked): ListFilters|InvalidValue
    {
        $mind = Mind::tryFrom($asked->mind);
        if ($mind === null) {
            return new InvalidValue('mind', "\"{$asked->mind}\" is not owner, claude, chatgpt, gemini or muse");
        }
        if (!$asked->reader->reaches($mind)) {
            return new InvalidValue('mind', 'is another agent\'s own: yours and the owner\'s are open to you');
        }
        $kind = $asked->kind === null ? null : Kind::tryFrom($asked->kind);
        if ($asked->kind !== null && $kind === null) {
            return Kind::refused($asked->kind);
        }
        $from = self::moment($asked->happenedFrom, 'happened_from');
        if ($from instanceof InvalidValue) {
            return $from;
        }
        $to = self::moment($asked->happenedTo, 'happened_to');
        if ($to instanceof InvalidValue) {
            return $to;
        }

        return new ListFilters($mind, $kind, $from, $to);
    }

    private static function moment(?string $moment, string $field): DateTimeImmutable|InvalidValue|null
    {
        return $moment === null ? null : Moment::given($moment, $field);
    }
}
