<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ReadCore\Data\CoreToRead;
use App\Application\ReadCore\ReadCore;
use App\Application\Shared\Data\Core;
use App\Presentation\Http\GraphQL\CoreShapes;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainCore`: ReadCore; the memories every conversation starts with, by their score. */
final readonly class BrainCoreQuery
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        $core = $this->pipelines->run(ReadCore::class, new CoreToRead());

        return match (true) {
            $core instanceof Core => CoreShapes::of($core),
            $core instanceof BrokenPipe => throw new RuntimeException(
                'The core could not be read',
                0,
                $core->exception,
            ),
        };
    }
}
