<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Guidance\Role;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\GuidanceShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.saveBrainGuidance(input)`: SaveGuidance, by the caller; what was saved and its action. */
final readonly class SaveBrainGuidanceMutation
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
        $saved = $this->pipelines->run(SaveGuidance::class, new GuidanceToSave(
            $this->caller->by($client, null, null),
            Arguments::role(Arguments::string($input, 'role')) ?? Role::Rule,
            Arguments::string($input, 'memoryId'),
            Arguments::string($input, 'name'),
            Arguments::string($input, 'appliesWhen'),
            Arguments::string($input, 'why'),
            Arguments::string($input, 'text'),
            Arguments::string($input, 'origin'),
        ));

        return match (true) {
            $saved instanceof GuidanceSaved => [
                'guidance' => GuidanceShapes::of($saved->saved),
                'actionId' => $saved->action?->asString(),
                'userErrors' => [],
            ],
            $saved instanceof InvalidValue,
            $saved instanceof NotFound,
            $saved instanceof MemoryIsDeleted,
            $saved instanceof HasAnotherRole,
            $saved instanceof SeveralNotes,
            $saved instanceof SkillNameTaken,
            $saved instanceof ChangedMeanwhile => [
                'guidance' => null,
                'actionId' => null,
                'userErrors' => UserErrors::of($saved),
            ],
            $saved instanceof BrokenPipe => throw new RuntimeException(
                'The guidance could not be saved',
                0,
                $saved->exception,
            ),
        };
    }
}
