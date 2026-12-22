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
use RuntimeException;

/**
 * Update: the memory follows its record, but only when the record comes from the kind's leading
 * service: when it happened, its shape, its properties (merged) and its title, the title only
 * when the service's own title changed (the reference's small copy says what it was), so the
 * owner's renames stay. Any service refreshes its reference's small copy (a reference marked gone
 * is back) and adds the aliases the memory lacks. One action; none when nothing differs.
 */
final readonly class UpdateHandler implements Handler
{
    public function __construct(private MemoryStore $store, private Recorder $recorder)
    {
    }

    public function act(Candidate $candidate, Decision $decision, By $by): Handled
    {
        $message = $candidate->message;
        $memory = $decision->target === null ? null : $this->store->memory($decision->target);
        $reference = $this->store->referenceIn($candidate->mind, $message->address);
        if ($memory === null || $reference === null || !$reference->memory()->equals($memory->ref)) {
            throw new RuntimeException("No memory holds {$message->address} any more");
        }
        $changes = [
            ...($memory->kind->leadingService() === $candidate->service
                ? $this->follow($memory, $message, $reference)
                : []),
            ...self::refreshed($reference, $message),
            ...$this->newAliases($memory, $message),
        ];
        if ($changes === []) {
            return new Handled(null, $memory->ref->id);
        }
        $action = $this->recorder->record(
            $by,
            "update \"{$memory->title}\" from {$candidate->service}",
            $changes,
        );
        if ($action instanceof ChangedMeanwhile) {
            throw new RuntimeException("\"{$memory->title}\" changed meanwhile");
        }

        return new Handled($action, $memory->ref->id);
    }

    /**
     * The memory's own row following the record.
     *
     * @return list<RowChange>
     * @throws RuntimeException the memory can't take the record's values
     */
    private function follow(Memory $memory, CandidateMessage $message, Reference $reference): array
    {
        $titleBefore = $reference->smallCopy['title'] ?? null;
        $renamed = $message->title !== CandidateMessage::NO_TITLE && $titleBefore !== $message->title;
        $before = $memory->toRow();
        $after = Memory::fromRow([
            ...$before,
            'title' => $renamed ? $message->title : $memory->title,
            'happened_from' => $message->happenedFrom === null ? null : Moment::write($message->happenedFrom),
            'happened_to' => $message->happenedTo === null ? null : Moment::write($message->happenedTo),
            'happened_shape' => $message->shape?->asGeoJson(),
            'properties' => [...$memory->properties, ...$message->properties],
        ]);
        if ($after instanceof InvalidValue) {
            throw new RuntimeException("The memory can't follow the record: {$after->field} {$after->problem}");
        }

        return self::changed(Table::Memories, $before, $after->toRow());
    }

    /**
     * The reference's small copy as the record has it now.
     *
     * @return list<RowChange>
     */
    private static function refreshed(Reference $reference, CandidateMessage $message): array
    {
        $before = $reference->toRow();

        return self::changed(Table::References, $before, [
            ...$before,
            'small_copy' => self::smallCopyAfter($reference, $message),
            'gone_at' => null,
        ]);
    }

    /**
     * The small copy the record gives now; one without a title keeps the title the reference had,
     * so the service's earlier title is still known when it comes back (and the owner's rename stays).
     *
     * @return array<string, mixed>
     */
    private static function smallCopyAfter(Reference $reference, CandidateMessage $message): array
    {
        $copy = KeepHandler::smallCopy($message);
        $before = $reference->smallCopy['title'] ?? null;

        return array_key_exists('title', $copy) || !is_string($before) ? $copy : [...$copy, 'title' => $before];
    }

    /**
     * @return list<RowChange>
     * @throws RuntimeException
     */
    private function newAliases(Memory $memory, CandidateMessage $message): array
    {
        $existing = $this->store->aliasesOf($memory->ref);
        $changes = [];
        $added = [];
        foreach ($message->aliases as $name) {
            foreach ($existing as $alias) {
                if ($alias->isNamed($name)) {
                    continue 2;
                }
            }
            if (in_array(mb_strtolower(trim($name)), $added, true)) {
                continue;
            }
            $added[] = mb_strtolower(trim($name));
            $alias = Alias::fromRow([
                'mind' => $memory->ref->mind->value,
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

        return $changes;
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return list<RowChange>
     */
    private static function changed(Table $table, array $before, array $after): array
    {
        return Json::canonical($before) === Json::canonical($after) ? [] : [RowChange::update($table, $before, $after)];
    }
}
