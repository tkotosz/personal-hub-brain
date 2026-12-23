<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\LinkedMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\ListMemories\ReadModel\ListedMemory;
use App\Domain\Memory\Alias;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\Note;
use App\Domain\Memory\Reference;
use App\Domain\Memory\Shape;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use stdClass;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\json_decode;

/**
 * The application's values in the GraphQL schema's shapes (`schema/admin.graphql`): enum values in
 * capitals, moments in UTC with milliseconds, an item's id as `<mind>/<uuid>`, shapes as GeoJSON
 * objects, JSON objects as objects (`{}`, never `[]`).
 */
final readonly class Shapes
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /**
     * The memory a change gave (`owner/<uuid>`), read when the client asks for it: a function the
     * default field resolver calls, so a payload asked only for its user errors reads nothing.
     *
     * @return callable(): (array<string, mixed>|null)
     */
    public function memoryAt(Maker $reader, string $ref): callable
    {
        return function () use ($reader, $ref): ?array {
            $view = $this->pipelines->run(GetMemory::class, new WhichMemory($reader, $ref));
            if ($view instanceof BrokenPipe) {
                throw new RuntimeException('The memory could not be read', 0, $view->exception);
            }

            return $view instanceof MemoryView ? self::view($view) : null;
        };
    }

    /** @return array<string, mixed> */
    public static function view(MemoryView $view): array
    {
        $memory = $view->memory;

        return [
            'id' => $memory->ref->asString(),
            'mind' => self::enum($memory->ref->mind->value),
            'kind' => self::enum($memory->kind->value),
            'title' => $memory->title,
            'why' => $memory->why,
            'appliesWhen' => $memory->appliesWhen,
            'origin' => $memory->origin->text,
            'originMemoryId' => $memory->origin->memory?->asString(),
            'evidence' => $memory->origin->evidence,
            'happenedFrom' => self::optionalTime($memory->happenedAt?->from),
            'happenedTo' => self::optionalTime($memory->happenedAt?->to),
            'happenedIn' => $view->happenedIn === null ? null : self::summary($view->happenedIn),
            'happenedShape' => self::shape($memory->happenedShape),
            'recordedAt' => self::time($memory->recordedAt),
            'recordedInId' => $memory->recordedIn?->asString(),
            'recordedShape' => self::shape($memory->recordedShape),
            'properties' => self::object($memory->properties),
            'madeBy' => self::enum($memory->madeBy->value),
            'deletedAt' => self::optionalTime($memory->deletedAt),
            'notes' => array_map(self::note(...), $view->notes),
            'references' => array_map(self::reference(...), $view->references),
            'aliases' => array_map(self::alias(...), $view->aliases),
            'links' => array_map(self::link(...), $view->links),
            'happenedHere' => array_map(self::summary(...), $view->happenedHere),
            'happenedHereCount' => $view->happenedHereCount,
        ];
    }

    /** @return array<string, mixed> */
    public static function summary(Memory $memory): array
    {
        return [
            'id' => $memory->ref->asString(),
            'kind' => self::enum($memory->kind->value),
            'title' => $memory->title,
            'happenedFrom' => self::optionalTime($memory->happenedAt?->from),
            'deleted' => $memory->isDeleted(),
        ];
    }

    /** @return array<string, mixed> a BrainListedMemory */
    public static function listed(ListedMemory $listed): array
    {
        $memory = $listed->memory;

        return [
            'id' => $memory->ref->asString(),
            'kind' => self::enum($memory->kind->value),
            'title' => $memory->title,
            'happenedFrom' => self::optionalTime($memory->happenedAt?->from),
            'happenedTo' => self::optionalTime($memory->happenedAt?->to),
            'properties' => self::object($memory->properties),
            'score' => CoreShapes::points($listed->score),
            'linkCount' => $listed->links,
        ];
    }

    /** @return array<string, mixed> */
    public static function note(Note $note): array
    {
        return [
            'id' => new MemoryRef($note->mind, $note->id)->asString(),
            'text' => $note->text,
            'madeBy' => self::enum($note->madeBy->value),
            'writtenAt' => self::time($note->writtenAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function reference(Reference $reference): array
    {
        return [
            'id' => new MemoryRef($reference->mind, $reference->id)->asString(),
            'address' => $reference->address,
            'smallCopy' => self::object($reference->smallCopy),
            'goneAt' => self::optionalTime($reference->goneAt),
            'brokenAt' => self::optionalTime($reference->brokenAt),
            'madeBy' => self::enum($reference->madeBy->value),
            'addedAt' => self::time($reference->addedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function alias(Alias $alias): array
    {
        return [
            'id' => new MemoryRef($alias->mind, $alias->id)->asString(),
            'name' => $alias->name,
            'madeBy' => self::enum($alias->madeBy->value),
        ];
    }

    /** @return array<string, mixed> */
    public static function link(LinkedMemory $linked): array
    {
        $link = $linked->link;

        return [
            'id' => new MemoryRef($link->mind, $link->id)->asString(),
            'type' => self::enum($link->type->value),
            'status' => self::enum($link->status->value),
            'outgoing' => $linked->outgoing,
            'other' => [
                'id' => $linked->other->asString(),
                'kind' => self::enum($linked->otherKind->value),
                'title' => $linked->otherTitle,
                'happenedFrom' => null,
                'deleted' => $linked->otherDeleted,
            ],
            'madeBy' => self::enum($link->madeBy->value),
            'madeAt' => self::time($link->madeAt),
        ];
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function optionalTime(?DateTimeImmutable $time): ?string
    {
        return $time === null ? null : self::time($time);
    }

    /** A domain value as its GraphQL enum value: `part_of` → `PART_OF`. */
    private static function enum(string $value): string
    {
        return strtoupper($value);
    }

    /** @return array<mixed>|null the GeoJSON geometry as an object */
    private static function shape(?Shape $shape): ?array
    {
        if ($shape === null) {
            return null;
        }
        $geometry = json_decode($shape->asGeoJson(), true);

        return is_array($geometry) ? $geometry : throw new RuntimeException('A shape that is not GeoJSON');
    }

    /**
     * @param array<string, mixed> $object
     * @return array<string, mixed>|stdClass an empty one as `{}`
     */
    private static function object(array $object): array|stdClass
    {
        return $object === [] ? new stdClass() : $object;
    }
}
