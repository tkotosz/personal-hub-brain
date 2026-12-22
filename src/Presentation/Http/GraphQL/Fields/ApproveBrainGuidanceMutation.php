<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ApproveGuidance\ApproveGuidance;
use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\GuidanceShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.approveBrainGuidance(input)`: ApproveGuidance, from the admin app only; what is in force now. */
final readonly class ApproveBrainGuidanceMutation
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
        $approved = $this->pipelines->run(ApproveGuidance::class, new GuidanceToApprove(
            $this->caller->surelyBy($client),
            Arguments::string($input, 'memoryId') ?? '',
            Arguments::string($input, 'digest') ?? '',
        ));

        return match (true) {
            $approved instanceof ListedGuidance => [
                'guidance' => GuidanceShapes::of($approved),
                'userErrors' => [],
            ],
            $approved instanceof OnlyTheOwner,
            $approved instanceof InvalidValue,
            $approved instanceof NotFound,
            $approved instanceof MemoryIsDeleted,
            $approved instanceof TextChanged,
            $approved instanceof SkillNameTaken,
            $approved instanceof TooManyRules => [
                'guidance' => null,
                'userErrors' => UserErrors::of($approved),
            ],
            $approved instanceof BrokenPipe => throw new RuntimeException(
                'The guidance could not be approved',
                0,
                $approved->exception,
            ),
        };
    }
}
