<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\RemoveGuidance\Data\GuidanceRemoved;
use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\RemoveGuidance\RemoveGuidance;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.removeBrainGuidance(input)`: RemoveGuidance, from the admin app only; the memory it was. */
final readonly class RemoveBrainGuidanceMutation
{
    public function __construct(private Pipelines $pipelines, private Caller $caller)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args, Client $client): array
    {
        $removed = $this->pipelines->run(RemoveGuidance::class, new GuidanceToRemove(
            $this->caller->surelyBy($client),
            Arguments::string(Arguments::input($args), 'memoryId') ?? '',
        ));

        return match (true) {
            $removed instanceof GuidanceRemoved => [
                'memoryId' => $removed->memory->asString(),
                'userErrors' => [],
            ],
            $removed instanceof OnlyTheOwner,
            $removed instanceof InvalidValue,
            $removed instanceof NotFound => [
                'memoryId' => null,
                'userErrors' => UserErrors::of($removed),
            ],
            $removed instanceof BrokenPipe => throw new RuntimeException(
                'The guidance could not be removed',
                0,
                $removed->exception,
            ),
        };
    }
}
