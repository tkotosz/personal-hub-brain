<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\FindByAddress\FindByAddress;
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

/** `Query.brainMemoryAt(address)`: FindByAddress; null for an address no memory has. */
final readonly class BrainMemoryAtQuery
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
            FindByAddress::class,
            new WhichAddress($this->caller->maker($client), Arguments::string($args, 'address') ?? ''),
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
