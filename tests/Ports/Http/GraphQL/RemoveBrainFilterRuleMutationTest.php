<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\RemoveFilterRule\Data\FilterRuleToRemove;
use App\Application\RemoveFilterRule\RemoveFilterRule;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.removeBrainFilterRule`: the id as the command by the caller, the result and each refusal answered. */
final class RemoveBrainFilterRuleMutationTest extends TestCase
{
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation($input: RemoveBrainFilterRuleInput!)'
        . ' { removeBrainFilterRule(input: $input) '
        . '{ rule { id service kind sender subject keep reason madeBy madeAt } actionId settled '
        . 'userErrors { path code message } } }';

    public function testTheIdIsTheCommandByTheCaller(): void
    {
        $stand = StandIn::giving(self::removed());

        GraphQLPort::send(
            GraphQLPort::query(
                self::MUTATION,
                ['input' => ['id' => FilterRuleFixture::ID]],
                ['x-hub-client' => 'automations'],
            ),
            [RemoveFilterRule::class => $stand],
        );

        self::assertEquals(
            new FilterRuleToRemove(new By(Maker::Automations), FilterRuleFixture::ID),
            $stand->received(),
        );
    }

    public function testTheRuleRemovedAndItsActionAreAnswered(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['id' => FilterRuleFixture::ID]]),
            [RemoveFilterRule::class => StandIn::giving(self::removed())],
        );

        self::assertSame(['data' => ['removeBrainFilterRule' => [
            'rule' => FilterRuleFixture::shown(),
            'actionId' => self::ACTION,
            'settled' => 0,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    public function testARuleThatIsNotThereIsAUserError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['id' => FilterRuleFixture::ID]]),
            [RemoveFilterRule::class => StandIn::giving(new NotFound('filter rule', FilterRuleFixture::ID))],
        );

        self::assertSame(['data' => ['removeBrainFilterRule' => [
            'rule' => null,
            'actionId' => null,
            'settled' => 0,
            'userErrors' => [[
                'path' => null,
                'code' => 'NOT_FOUND',
                'message' => 'There is no filter rule ' . FilterRuleFixture::ID . '.',
            ]],
        ]]], Responses::json($answer));
    }

    public function testAnIdThatIsNoUuidIsAUserErrorNamingTheField(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['id' => 'abc']]),
            [RemoveFilterRule::class => StandIn::giving(new InvalidValue('id', 'is not a UUID'))],
        );

        self::assertSame(['data' => ['removeBrainFilterRule' => [
            'rule' => null,
            'actionId' => null,
            'settled' => 0,
            'userErrors' => [['path' => ['input', 'id'], 'code' => 'INVALID_VALUE', 'message' => 'id is not a UUID']],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['id' => FilterRuleFixture::ID]]),
            [RemoveFilterRule::class => StandIn::giving(
                new BrokenPipe(new RuntimeException('down'), 'RemoveFilterRule'),
            )],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function removed(): FilterRuleChanged
    {
        $action = Id::from(self::ACTION);

        return new FilterRuleChanged(
            FilterRuleFixture::mail(),
            $action instanceof Id ? $action : throw new RuntimeException('no id'),
            0,
        );
    }
}
