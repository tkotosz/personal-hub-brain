<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\ListFilterRules\Data\FilterRuleList;
use App\Application\ListFilterRules\Data\FilterRulesToList;
use App\Application\ListFilterRules\ListFilterRules;
use App\Domain\Intake\FilterRule;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\FilterRuleShapes;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Query.brainFilterRules(service)`: ListFilterRules; every filter rule, newest first. */
final readonly class BrainFilterRulesQuery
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
        $list = $this->pipelines->run(
            ListFilterRules::class,
            new FilterRulesToList(Arguments::string($args, 'service')),
        );

        return match (true) {
            $list instanceof FilterRuleList => array_map(
                static fn (FilterRule $rule): array => FilterRuleShapes::of($rule),
                $list->rules,
            ),
            $list instanceof BrokenPipe => throw new RuntimeException(
                'The filter rules could not be read',
                0,
                $list->exception,
            ),
        };
    }
}
