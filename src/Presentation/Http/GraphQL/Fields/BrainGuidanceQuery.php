<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ListGuidance\Data\GuidanceList;
use App\Application\ListGuidance\Data\GuidanceToList;
use App\Application\ListGuidance\ListGuidance;
use App\Domain\Guidance\Role;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\GuidanceShapes;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainGuidance(role, name)`: ListGuidance; what guides Claude and what waits for the owner. */
final readonly class BrainGuidanceQuery
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>>
     */
    public function __invoke(array $args): array
    {
        $list = $this->pipelines->run(ListGuidance::class, new GuidanceToList(
            Role::tryFrom(Arguments::enum($args, 'role') ?? ''),
            Arguments::string($args, 'name'),
        ));

        return match (true) {
            $list instanceof GuidanceList => array_map(GuidanceShapes::of(...), $list->guidance),
            $list instanceof BrokenPipe => throw new RuntimeException(
                'The guidance could not be read',
                0,
                $list->exception,
            ),
        };
    }
}
