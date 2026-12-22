<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\GetMemory\Data\WhichMemory;
use App\Application\GetMemory\GetMemory;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\Shapes;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainMemory(id)`: GetMemory; null for an id that names no memory. */
final readonly class BrainMemoryQuery
{
    public function __construct(private Pipelines $pipelines, private Caller $caller)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>|null
     */
    public function __invoke(array $args, Client $client): ?array
    {
        $view = $this->pipelines->run(
            GetMemory::class,
            new WhichMemory($this->caller->maker($client), Arguments::string($args, 'id') ?? ''),
        );

        return match (true) {
            $view instanceof MemoryView => Shapes::view($view),
            $view instanceof InvalidValue, $view instanceof NotFound => null,
            $view instanceof BrokenPipe => throw new RuntimeException(
                'The memory could not be read',
                0,
                $view->exception,
            ),
        };
    }
}
