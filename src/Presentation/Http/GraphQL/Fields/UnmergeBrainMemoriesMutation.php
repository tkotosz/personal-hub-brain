<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\Shared\Error\NotFound;
use App\Application\UnmergeMemories\Data\MergeToTakeBack;
use App\Application\UnmergeMemories\Data\Unmerged;
use App\Application\UnmergeMemories\Error\MergeTakenBack;
use App\Application\UnmergeMemories\Error\NotAMerge;
use App\Application\UnmergeMemories\UnmergeMemories;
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
 * `Mutation.unmergeBrainMemories(input)`: UnmergeMemories, by the caller; the memory brought back
 * as it is now (read when asked for) and the unmerge's action to undo it by.
 */
final readonly class UnmergeBrainMemoriesMutation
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
        $unmerged = $this->pipelines->run(UnmergeMemories::class, new MergeToTakeBack(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'actionId') ?? '',
        ));

        return match (true) {
            $unmerged instanceof Unmerged => [
                'memory' => $this->shapes->memoryAt($this->caller->maker($client), $unmerged->back->asString()),
                'actionId' => $unmerged->action->asString(),
                'userErrors' => [],
            ],
            $unmerged instanceof InvalidValue,
            $unmerged instanceof NotFound,
            $unmerged instanceof NotAMerge,
            $unmerged instanceof MergeTakenBack,
            $unmerged instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($unmerged),
            ],
            $unmerged instanceof BrokenPipe => throw new RuntimeException(
                'The memories could not be unmerged',
                0,
                $unmerged->exception,
            ),
        };
    }
}
