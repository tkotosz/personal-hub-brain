<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\Merged;
use App\Application\MergeMemories\Error\BothLed;
use App\Application\MergeMemories\Error\DifferentKinds;
use App\Application\MergeMemories\Error\DifferentMinds;
use App\Application\MergeMemories\Error\KeepTheLed;
use App\Application\MergeMemories\Error\SameMemory;
use App\Application\MergeMemories\MergeMemories;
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

/**
 * `Mutation.mergeBrainMemories(input)`: MergeMemories, by the caller; the memory kept as it is now
 * (read when asked for), the merge's action to undo it by (none for a preview) and what the merge
 * does.
 */
final readonly class MergeBrainMemoriesMutation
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
        $merged = $this->pipelines->run(MergeMemories::class, new MemoriesToMerge(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'intoId') ?? '',
            Arguments::string($input, 'memoryId') ?? '',
            ($input['preview'] ?? false) === true,
        ));

        return match (true) {
            $merged instanceof Merged => [
                'memory' => $this->shapes->memoryAt($this->caller->maker($client), $merged->summary->kept->asString()),
                'actionId' => $merged->action?->asString(),
                'summary' => [
                    'movedNotes' => $merged->summary->notes,
                    'movedReferences' => count($merged->summary->references),
                    'movedAliases' => $merged->summary->aliases,
                    'movedLinks' => $merged->summary->links,
                    'pointingAtKept' => $merged->summary->pointing,
                    'filled' => $merged->summary->filled,
                    'dropped' => $merged->summary->dropped,
                ],
                'userErrors' => [],
            ],
            $merged instanceof InvalidValue,
            $merged instanceof NotFound,
            $merged instanceof MemoryIsDeleted,
            $merged instanceof SameMemory,
            $merged instanceof DifferentKinds,
            $merged instanceof DifferentMinds,
            $merged instanceof BothLed,
            $merged instanceof KeepTheLed,
            $merged instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'summary' => null,
                'userErrors' => UserErrors::of($merged),
            ],
            $merged instanceof BrokenPipe => throw new RuntimeException(
                'The memories could not be merged',
                0,
                $merged->exception,
            ),
        };
    }
}
