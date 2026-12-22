<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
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

/** `Mutation.createBrainMemory(input)`: CreateMemory, by the caller; the memory made, read when asked for. */
final readonly class CreateBrainMemoryMutation
{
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
        $recorded = $this->pipelines->run(CreateMemory::class, new NewMemory(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::enum($input, 'mind') ?? 'owner',
            Arguments::enum($input, 'kind') ?? '',
            Arguments::string($input, 'title') ?? '',
            Arguments::string($input, 'origin') ?? '',
            originMemory: Arguments::string($input, 'originMemoryId'),
            evidence: Arguments::string($input, 'evidence'),
            why: Arguments::string($input, 'why'),
            appliesWhen: Arguments::string($input, 'appliesWhen'),
            happenedFrom: Arguments::string($input, 'happenedFrom'),
            happenedTo: Arguments::string($input, 'happenedTo'),
            happenedIn: Arguments::string($input, 'happenedInId'),
            happenedShape: Arguments::geoJson($input, 'happenedShape'),
            recordedIn: Arguments::string($input, 'recordedInId'),
            recordedShape: Arguments::geoJson($input, 'recordedShape'),
            properties: $input['properties'] ?? [],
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
            $recorded instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($recorded),
            ],
            $recorded instanceof BrokenPipe => throw new RuntimeException(
                'The memory could not be made',
                0,
                $recorded->exception,
            ),
        };
    }
}
