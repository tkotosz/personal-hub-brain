<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\RemoveNote\Data\NoteToRemove;
use App\Application\RemoveNote\RemoveNote;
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

/** `Mutation.removeBrainNote(input)`: RemoveNote, by the caller; the memory the note belongs to, read when asked for. */
final readonly class RemoveBrainNoteMutation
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
        $recorded = $this->pipelines->run(
            RemoveNote::class,
            new NoteToRemove(
                $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
                Arguments::string($input, 'noteId') ?? '',
            ),
        );

        return match (true) {
            $recorded instanceof Recorded => [
                'memory' => $this->shapes->memoryAt($this->caller->maker($client), $recorded->memory),
                'actionId' => $recorded->action?->asString(),
                'userErrors' => [],
            ],
            $recorded instanceof InvalidValue,
            $recorded instanceof NotFound,
            $recorded instanceof MemoryIsDeleted,
            $recorded instanceof ChangedMeanwhile => [
                'memory' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($recorded),
            ],
            $recorded instanceof BrokenPipe => throw new RuntimeException(
                'The note could not be removed',
                0,
                $recorded->exception,
            ),
        };
    }
}
