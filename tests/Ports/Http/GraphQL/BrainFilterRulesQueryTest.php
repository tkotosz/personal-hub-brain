<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ListFilterRules\Data\FilterRuleList;
use App\Application\ListFilterRules\Data\FilterRulesToList;
use App\Application\ListFilterRules\ListFilterRules;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainFilterRules`: the service made into ListFilterRules' command, the rules as they stand. */
final class BrainFilterRulesQueryTest extends TestCase
{
    private const string QUERY = 'query($service: String) { brainFilterRules(service: $service) { id service kind'
        . ' sender subject keep reason madeBy madeAt } }';

    public function testTheServiceIsTheCommand(): void
    {
        $stand = StandIn::giving(new FilterRuleList([]));

        GraphQLPort::send(GraphQLPort::query(self::QUERY, ['service' => 'mail']), [ListFilterRules::class => $stand]);

        self::assertEquals(new FilterRulesToList('mail'), $stand->received());
    }

    public function testWithoutAServiceEveryRuleIsAsked(): void
    {
        $stand = StandIn::giving(new FilterRuleList([]));

        GraphQLPort::send(GraphQLPort::query(self::QUERY), [ListFilterRules::class => $stand]);

        self::assertEquals(new FilterRulesToList(null), $stand->received());
    }

    public function testTheRulesAreShownInTheOrderGiven(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ListFilterRules::class => StandIn::giving(new FilterRuleList([FilterRuleFixture::mail()]))],
        );

        self::assertSame(
            ['data' => ['brainFilterRules' => [FilterRuleFixture::shown()]]],
            Responses::json($answer),
        );
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ListFilterRules::class => StandIn::giving(
                new BrokenPipe(new RuntimeException('down'), 'ListFilterRules'),
            )],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }
}
