<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/**
 * A memory already holds the record's reference: it is updated, or its reference marked gone when
 * the service deleted the record. A deletion of a record no memory holds is forgotten: nothing to
 * keep. A reference held by a memory that was deleted is neither updated nor marked: an observed
 * record waits for an answer (forget is the only choice: the deleted memory still holds the
 * reference, so no new memory can keep it until that one is restored), a deleted one is forgotten.
 * Only the owner's mind is followed: proposals are the owner's.
 */
final readonly class KnownReference implements Classifier
{
    public function __construct(private MemoryStore $store)
    {
    }

    /** @throws RuntimeException */
    public function classify(Candidate $candidate): ?Decision
    {
        $message = $candidate->message;
        $deleted = $message->change === Change::Deleted;
        $reference = $this->store->referenceIn($candidate->mind, $message->address);
        if ($reference === null) {
            return $deleted ? Decision::forget(["deleted at {$candidate->service} before the brain kept it"]) : null;
        }
        $holder = $this->store->memory($reference->memory());
        if ($holder === null || $holder->isDeleted()) {
            return $deleted
                ? Decision::forget(["deleted at {$candidate->service}; the memory holding it was deleted"])
                : Decision::hold(
                    "the memory holding {$message->address} was deleted: restore it to follow the record again",
                    [Decision::forget(['forgotten by choice'])],
                );
        }

        return $deleted
            ? Decision::markGone($reference->memory(), ["{$candidate->service} deleted it"])
            : Decision::update($reference->memory(), ["a memory already holds {$message->address}"]);
    }
}
