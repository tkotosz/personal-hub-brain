<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\Shared\Error\NotFound;
use App\Application\UndoAction\Data\ActionToUndo;
use App\Application\UndoAction\Data\Undone;
use App\Application\UndoAction\Error\AlreadyUndone;
use App\Application\UndoAction\Error\UndoBlocked;
use App\Application\UndoAction\UndoAction;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\ActionShapes;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.undoBrainAction(input)`: UndoAction, by the caller; the action taken back and the undo to undo it by. */
final readonly class UndoBrainActionMutation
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
        $input = Arguments::input($args);
        $undone = $this->pipelines->run(UndoAction::class, new ActionToUndo(
            $this->caller->by($client, Arguments::string($input, 'context'), Arguments::string($input, 'reason')),
            Arguments::string($input, 'actionId') ?? '',
        ));

        return match (true) {
            $undone instanceof Undone => [
                'actionId' => $undone->undo->asString(),
                'undone' => ActionShapes::recorded($undone->takenBack),
                'userErrors' => [],
            ],
            $undone instanceof InvalidValue,
            $undone instanceof NotFound,
            $undone instanceof AlreadyUndone,
            $undone instanceof UndoBlocked,
            $undone instanceof ChangedMeanwhile => [
                'actionId' => null,
                'undone' => null,
                'userErrors' => UserErrors::of($undone),
            ],
            $undone instanceof BrokenPipe => throw new RuntimeException(
                'The action could not be undone',
                0,
                $undone->exception,
            ),
        };
    }
}
