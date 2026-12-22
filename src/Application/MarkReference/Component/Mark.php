<?php

declare(strict_types=1);

namespace App\Application\MarkReference\Component;

use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\Shared\Data\ItemToRecord;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Items;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Reference;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * The reference marked gone or broken, since the moment given or now. One marked already keeps
 * its first moment: nothing changes. The memory is kept, whatever happens to its data.
 */
final readonly class Mark
{
    public function __construct(private Items $items, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(ReferenceMark $mark): ItemToRecord|InvalidValue|NotFound|MemoryIsDeleted
    {
        $column = match ($mark->mark) {
            'gone' => 'gone_at',
            'broken' => 'broken_at',
            default => null,
        };
        if ($column === null) {
            return new InvalidValue('mark', 'is not gone or broken');
        }
        $since = $mark->since === null ? $this->clock->now() : Moment::given($mark->since, 'since');
        if ($since instanceof InvalidValue) {
            return $since;
        }
        $reference = $this->items->reference($mark->by, $mark->reference);
        if (!$reference instanceof Reference) {
            return $reference;
        }
        $row = $reference->toRow();
        $marked = $row[$column] === null ? [...$row, $column => Moment::write($since)] : $row;

        return new ItemToRecord(
            $mark->by,
            "mark the reference {$reference->address} {$mark->mark}",
            Table::References,
            new ItemRef($reference->mind, $reference->id),
            $reference->memory(),
            $row,
            $marked,
        );
    }
}
