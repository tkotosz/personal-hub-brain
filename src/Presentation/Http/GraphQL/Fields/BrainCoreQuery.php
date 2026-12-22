<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ReadCore\Data\CoreToRead;
use App\Application\ReadCore\ReadCore;
use App\Application\Shared\Data\Core;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Mind;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\CoreShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use GraphQL\Error\UserError;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainCore`: ReadCore; the memories every conversation starts with, by their score. */
final readonly class BrainCoreQuery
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
        $core = $this->pipelines->run(ReadCore::class, new CoreToRead(
            $this->caller->maker($client),
            Mind::tryFrom(Arguments::enum($args, 'mind') ?? ''),
        ));

        return match (true) {
            $core instanceof Core => CoreShapes::of($core),
            $core instanceof InvalidValue => throw new UserError(UserErrors::of($core)[0]['message']),
            $core instanceof BrokenPipe => throw new RuntimeException(
                'The core could not be read',
                0,
                $core->exception,
            ),
        };
    }
}
