<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\AddAlias\AddAlias;
use App\Application\AddAlias\Data\AliasToAdd;
use App\Application\AddAlias\Error\AliasTaken;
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

/** `Mutation.addBrainAlias(input)`: AddAlias, by the caller; the memory named, read when asked for. */
final readonly class AddBrainAliasMutation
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
        $recorded = $this->pipelines->run(AddAlias::class, new AliasToAdd(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'memoryId') ?? '',
            Arguments::string($input, 'alias') ?? '',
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
            $recorded instanceof AliasTaken,
            $recorded instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($recorded),
            ],
            $recorded instanceof BrokenPipe => throw new RuntimeException(
                'The alias could not be added',
                0,
                $recorded->exception,
            ),
        };
    }
}
