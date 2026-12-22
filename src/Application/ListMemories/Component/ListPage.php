<?php

declare(strict_types=1);

namespace App\Application\ListMemories\Component;

use App\Application\ListMemories\Data\MemoriesToList;
use App\Application\ListMemories\ReadModel\ListFilters;
use App\Application\ListMemories\ReadModel\MemoryList;
use App\Application\ListMemories\ReadModel\MemoryPage;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Moment;
use DateTimeImmutable;
use RuntimeException;

/** A page of the owner's memories of a kind: 20 unless asked, at most 100, going on after the memory given. */
final readonly class ListPage
{
    public const int USUAL = 20;
    public const int MOST = 100;

    public function __construct(private MemoryList $list)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(MemoriesToList $asked): MemoryPage|InvalidValue
    {
        $filters = self::filters($asked);
        if ($filters instanceof InvalidValue) {
            return $filters;
        }
        $first = $asked->first ?? self::USUAL;
        if ($first < 1) {
            return new InvalidValue('first', 'must be at least 1');
        }
        $after = $asked->after === null ? null : Id::from($asked->after);
        if ($after instanceof InvalidValue) {
            return new InvalidValue('after', 'is not the id of a memory');
        }

        return $this->list->page($filters, min($first, self::MOST), $after);
    }

    private static function filters(MemoriesToList $asked): ListFilters|InvalidValue
    {
        $kind = Kind::tryFrom($asked->kind);
        if ($kind === null) {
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

        return new ListFilters($kind, $from, $to);
    }

    private static function moment(?string $moment, string $field): DateTimeImmutable|InvalidValue|null
    {
        return $moment === null ? null : Moment::given($moment, $field);
    }
}
