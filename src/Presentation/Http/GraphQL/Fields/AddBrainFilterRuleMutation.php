<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\AddFilterRule\AddFilterRule;
use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\RuleExists;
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

/** `Mutation.addBrainFilterRule(input)`: AddFilterRule, by the caller; the rule, its action and the held proposals it decided. */
final readonly class AddBrainFilterRuleMutation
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
        $added = $this->pipelines->run(AddFilterRule::class, new FilterRuleToAdd(
            $this->caller->by($client, null, null),
            Arguments::string($input, 'service') ?? '',
            Arguments::enum($input, 'kind') ?? '',
            Arguments::string($input, 'sender'),
            Arguments::string($input, 'subject'),
            ($input['keep'] ?? null) === true,
            Arguments::string($input, 'reason') ?? '',
        ));

        return match (true) {
            $added instanceof FilterRuleChanged => [
                'rule' => FilterRuleShapes::of($added->rule),
                'actionId' => $added->action->asString(),
                'settled' => $added->settled,
                'userErrors' => [],
            ],
            $added instanceof InvalidValue,
            $added instanceof RuleExists,
            $added instanceof ChangedMeanwhile => [
                'rule' => null,
                'actionId' => null,
                'settled' => 0,
                'userErrors' => UserErrors::of($added),
            ],
            $added instanceof BrokenPipe => throw new RuntimeException(
                'The filter rule could not be added',
                0,
                $added->exception,
            ),
        };
    }
}
