<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ListGuidance\Data\GuidanceList;
use App\Application\ListGuidance\Data\GuidanceToList;
use App\Application\ListGuidance\ListGuidance;
use App\Domain\Guidance\Role;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Query.brainGuidance`: the role and name as the command, the guidance as it is given. */
final class BrainGuidanceQueryTest extends TestCase
{
    private const string QUERY = 'query($role: BrainGuidanceRole, $name: String) {'
        . ' brainGuidance(role: $role, name: $name) ' . GuidanceFixture::FIELDS . ' }';

    public function testTheRoleAndTheNameAreTheCommand(): void
    {
        $stand = StandIn::giving(new GuidanceList([]));

        GraphQLPort::send(
            GraphQLPort::query(self::QUERY, ['role' => 'SKILL', 'name' => 'tea']),
            [ListGuidance::class => $stand],
        );

        self::assertEquals(new GuidanceToList(Role::Skill, 'tea'), $stand->received());
    }

    public function testARuleIsAskedByItsNameOrByItsEarlierOne(): void
    {
        foreach (['RULE', 'CORE'] as $role) {
            $stand = StandIn::giving(new GuidanceList([]));

            GraphQLPort::send(GraphQLPort::query(self::QUERY, ['role' => $role]), [ListGuidance::class => $stand]);

            self::assertEquals(new GuidanceToList(Role::Rule, null), $stand->received(), $role);
        }
    }

    public function testWithoutThemAllOfItIsAsked(): void
    {
        $stand = StandIn::giving(new GuidanceList([]));

        GraphQLPort::send(GraphQLPort::query(self::QUERY), [ListGuidance::class => $stand]);

        self::assertEquals(new GuidanceToList(null, null), $stand->received());
    }

    public function testWhatIsInForceAndWhatWaitsAreShownApart(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ListGuidance::class => StandIn::giving(new GuidanceList([GuidanceFixture::skill()]))],
        );

        self::assertSame(['data' => ['brainGuidance' => [GuidanceFixture::shown()]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::QUERY),
            [ListGuidance::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ListGuidance'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }
}
