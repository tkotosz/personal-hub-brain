<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\RemoveFilterRule\Data\FilterRuleToRemove;
use App\Application\RemoveFilterRule\RemoveFilterRule;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\NotFound;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\FilterRuleShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.removeBrainFilterRule(input)`: RemoveFilterRule, by the caller; the rule removed and its action. */
final readonly class RemoveBrainFilterRuleMutation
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
        $removed = $this->pipelines->run(RemoveFilterRule::class, new FilterRuleToRemove(
            $this->caller->by($client, null, null),
            Arguments::string($input, 'id') ?? '',
        ));

        return match (true) {
            $removed instanceof FilterRuleChanged => [
                'rule' => FilterRuleShapes::of($removed->rule),
                'actionId' => $removed->action->asString(),
                'settled' => $removed->settled,
                'userErrors' => [],
            ],
            $removed instanceof InvalidValue,
            $removed instanceof NotFound,
            $removed instanceof ChangedMeanwhile => [
                'rule' => null,
                'actionId' => null,
                'settled' => 0,
                'userErrors' => UserErrors::of($removed),
            ],
            $removed instanceof BrokenPipe => throw new RuntimeException(
                'The filter rule could not be removed',
                0,
                $removed->exception,
            ),
        };
    }
}
