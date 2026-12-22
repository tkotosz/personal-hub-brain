<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Application\Shared\Data\By;
use App\Application\Shared\Recorder;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Alias;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Reference;
use Psr\Clock\ClockInterface;
use RuntimeException;

/**
 * Keep: a new memory of the proposal's kind, made by the system, holding the record's reference
 * (its small copy and the title) and its aliases, and its text as evidence; one action. A record
 * whose address a memory holds already is not kept again.
 */
final readonly class KeepHandler implements Handler
{
    public function __construct(
        private MemoryStore $store,
        private Recorder $recorder,
        private ClockInterface $clock,
    ) {
    }

    public function act(Candidate $candidate, Decision $decision, By $by): Handled
    {
        $message = $candidate->message;
        if ($this->store->referenceIn($candidate->mind, $message->address) !== null) {
            throw new RuntimeException("A memory holds {$message->address} already");
        }
        $now = Moment::write($this->clock->now());
        $memory = Memory::fromRow([
            'mind' => $candidate->mind->value,
            'id' => $this->store->nextId()->asString(),
            'kind' => $message->kind->value,
            'title' => $message->title,
            'why' => null,
            'applies_when' => null,
            'origin' => "proposed by {$candidate->service}",
            'origin_mind' => null,
            'origin_id' => null,
            'evidence' => $message->evidence,
            'happened_from' => $message->happenedFrom === null ? null : Moment::write($message->happenedFrom),
            'happened_to' => $message->happenedTo === null ? null : Moment::write($message->happenedTo),
            'happened_in_mind' => null,
            'happened_in_id' => null,
            'happened_shape' => $message->shape?->asGeoJson(),
            'recorded_at' => $now,
            'recorded_in_mind' => null,
            'recorded_in_id' => null,
            'recorded_shape' => null,
            'properties' => $message->properties,
            'made_by' => Maker::System->value,
            'deleted_at' => null,
        ]);
        if ($memory instanceof InvalidValue) {
            throw new RuntimeException("The memory can't be made: {$memory->field} {$memory->problem}");
        }
        $reference = Reference::fromRow([
            'mind' => $candidate->mind->value,
            'id' => $this->store->nextId()->asString(),
            'memory_id' => $memory->ref->id->asString(),
            'address' => $message->address,
            'small_copy' => self::smallCopy($message),
            'gone_at' => null,
            'broken_at' => null,
            'made_by' => Maker::System->value,
            'added_at' => $now,
        ]);
        if ($reference instanceof InvalidValue) {
            throw new RuntimeException("The reference can't be made: {$reference->field} {$reference->problem}");
        }
        $changes = [
            RowChange::add(Table::Memories, $memory->toRow()),
            RowChange::add(Table::References, $reference->toRow()),
        ];
        $named = [];
        foreach ($message->aliases as $name) {
            if (in_array(mb_strtolower(trim($name)), $named, true)) {
                continue; // a name is held once in any case
            }
            $named[] = mb_strtolower(trim($name));
            $alias = Alias::fromRow([
                'mind' => $candidate->mind->value,
                'id' => $this->store->nextId()->asString(),
                'memory_id' => $memory->ref->id->asString(),
                'alias' => $name,
                'made_by' => Maker::System->value,
            ]);
            if ($alias instanceof InvalidValue) {
                throw new RuntimeException("The alias can't be made: {$alias->field} {$alias->problem}");
            }
            $changes[] = RowChange::add(Table::Aliases, $alias->toRow());
        }
        $action = $this->recorder->record($by, "keep \"{$memory->title}\"", $changes);
        if ($action instanceof ChangedMeanwhile) {
            throw new RuntimeException("{$message->address} was kept meanwhile");
        }

        return new Handled($action, $memory->ref->id);
    }

    /**
     * What the reference keeps of the record: the proposal's small copy and its title (a record
     * with no title leaves it out, so a title it gets later is not taken for a rename).
     *
     * @return array<string, mixed>
     */
    public static function smallCopy(CandidateMessage $message): array
    {
        return Json::object([
            ...$message->smallCopy,
            ...($message->title === CandidateMessage::NO_TITLE ? [] : ['title' => $message->title]),
        ]);
    }
}
