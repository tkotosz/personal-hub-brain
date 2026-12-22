<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\MarkReference\Data\ReferenceMark;
use App\Application\MarkReference\MarkReference;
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

/** `Mutation.markBrainReference(input)`: MarkReference, by the caller; the memory it is on, read when asked for. */
final readonly class MarkBrainReferenceMutation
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
        $recorded = $this->pipelines->run(MarkReference::class, new ReferenceMark(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'referenceId') ?? '',
            Arguments::enum($input, 'mark') ?? '',
            Arguments::string($input, 'since'),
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
                'The reference could not be marked',
                0,
                $recorded->exception,
            ),
        };
    }
}
