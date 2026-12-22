<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\MarkReference\Component\Mark;
use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\Shared\Component\RecordItem;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\ItemToRecord;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Memory\ItemRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * Mark gone: the record's reference marked gone at the service, now, as MarkReference does; the
 * memory is kept. A reference marked already: nothing recorded.
 */
final readonly class MarkGoneHandler implements Handler
{
    public function __construct(private MemoryStore $store, private Mark $mark, private RecordItem $record)
    {
    }

    public function act(Candidate $candidate, Decision $decision, By $by): Handled
    {
        $address = $candidate->message->address;
        $reference = $this->store->referenceIn($candidate->mind, $address);
        if ($reference === null) {
            throw new RuntimeException("No memory holds {$address} any more");
        }
        $item = ($this->mark)(new ReferenceMark(
            $by,
            new ItemRef($reference->mind, $reference->id)->asString(),
            'gone',
        ));
        if (!$item instanceof ItemToRecord) {
            throw new RuntimeException("{$address} can't be marked gone: " . get_debug_type($item));
        }
        $recorded = ($this->record)($item);
        if ($recorded instanceof ChangedMeanwhile) {
            throw new RuntimeException("{$address} changed meanwhile");
        }

        return new Handled($recorded->action, $reference->memoryId);
    }
}
