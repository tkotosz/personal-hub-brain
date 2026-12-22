<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\CountOpening\CountOpening;
use App\Application\CountOpening\Data\MemoryOpened;
use App\Application\CountOpening\Data\OpeningSeen;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.countBrainMemoryOpening(input)`: CountOpening, by the caller; whether it counted. */
final readonly class CountBrainMemoryOpeningMutation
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
        $seen = $this->pipelines->run(CountOpening::class, new MemoryOpened(
            $this->caller->surelyBy($client),
            Arguments::string(Arguments::input($args), 'memoryId') ?? '',
        ));

        return match (true) {
            $seen instanceof OpeningSeen => ['counted' => $seen->counted, 'userErrors' => []],
            $seen instanceof InvalidValue,
            $seen instanceof NotFound,
            $seen instanceof MemoryIsDeleted => ['counted' => false, 'userErrors' => UserErrors::of($seen)],
            $seen instanceof BrokenPipe => throw new RuntimeException(
                'The opening could not be counted',
                0,
                $seen->exception,
            ),
        };
    }
}
