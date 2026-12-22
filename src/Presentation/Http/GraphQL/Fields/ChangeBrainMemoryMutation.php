<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ChangeMemory\ChangeMemory;
use App\Application\ChangeMemory\Data\MemoryChanges;
use App\Application\ChangeMemory\Error\FieldLocked;
use App\Application\Shared\Data\Recorded;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\Shapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * `Mutation.changeBrainMemory(input)`: ChangeMemory, by the caller. A field the input leaves out
 * stays as it is; one given as null is emptied. The memory as it is now, read when asked for.
 */
final readonly class ChangeBrainMemoryMutation
{
    /** The input's fields that change a memory, and the domain's name for each. */
    private const array FIELDS = [
        'title' => 'title',
        'why' => 'why',
        'appliesWhen' => 'applies_when',
        'origin' => 'origin',
        'originMemoryId' => 'origin_memory',
        'evidence' => 'evidence',
        'happenedFrom' => 'happened_from',
        'happenedTo' => 'happened_to',
        'happenedInId' => 'happened_in',
        'happenedShape' => 'happened_shape',
        'recordedInId' => 'recorded_in',
        'recordedShape' => 'recorded_shape',
        'properties' => 'properties',
    ];

    public function __construct(private Pipelines $pipelines, private Caller $caller, private Shapes $shapes)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args, Client $client): array
    {
        $input = Arguments::input($args);
        $fields = [];
        foreach (self::FIELDS as $name => $field) {
            if (Arguments::has($input, $name)) {
                $fields[$field] = str_ends_with($name, 'Shape') ? Arguments::geoJson($input, $name) : $input[$name];
            }
        }
        $recorded = $this->pipelines->run(ChangeMemory::class, new MemoryChanges(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'memoryId') ?? '',
            $fields,
        ));

        return match (true) {
            $recorded instanceof Recorded => [
                'memory' => $this->shapes->memoryAt($this->caller->maker($client), $recorded->memory),
                'actionId' => $recorded->action?->asString(),
                'userErrors' => [],
            ],
            $recorded instanceof InvalidValue,
            $recorded instanceof NotFound,
            $recorded instanceof MemoryIsDeleted,
            $recorded instanceof FieldLocked,
            $recorded instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($recorded),
            ],
            $recorded instanceof BrokenPipe => throw new RuntimeException(
                'The memory could not be changed',
                0,
                $recorded->exception,
            ),
        };
    }
}
