<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\AddFilterRule\AddFilterRule;
use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\FilterRuleChanged;
use App\Application\Shared\Error\RuleExists;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.addBrainFilterRule`: the input as the command by the caller, the result and each refusal answered. */
final class AddBrainFilterRuleMutationTest extends TestCase
{
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation($input: AddBrainFilterRuleInput!) { addBrainFilterRule(input: $input) '
        . '{ rule { id service kind sender subject keep reason madeBy madeAt } actionId settled '
        . 'userErrors { path code message } } }';

    public function testTheInputIsTheCommandByTheOwner(): void
    {
        $stand = StandIn::giving(self::added());

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'service' => 'mail',
            'kind' => 'MAIL',
            'sender' => 'kh.hu',
            'subject' => 'Statement',
            'keep' => false,
            'reason' => 'Bank noise',
        ]]), [AddFilterRule::class => $stand]);

        self::assertEquals(
            new FilterRuleToAdd(new By(Maker::Owner), 'mail', 'mail', 'kh.hu', 'Statement', false, 'Bank noise'),
            $stand->received(),
        );
    }

    public function testWhatIsLeftOutIsNotGivenAndTheClientIsTheMaker(): void
    {
        $stand = StandIn::giving(self::added());

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => [
                'service' => 'recipes',
                'kind' => 'TOPIC',
                'keep' => true,
                'reason' => 'Recipes are kept',
            ]], ['x-hub-client' => 'claude']),
            [AddFilterRule::class => $stand],
        );

        self::assertEquals(
            new FilterRuleToAdd(new By(Maker::Claude), 'recipes', 'topic', null, null, true, 'Recipes are kept'),
            $stand->received(),
        );
    }

    public function testTheRuleItsActionAndWhatItSettledAreAnswered(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => [
                'service' => 'mail',
                'kind' => 'MAIL',
                'sender' => 'x@example.com',
                'keep' => true,
                'reason' => 'r',
            ]]),
            [AddFilterRule::class => StandIn::giving(self::added())],
        );

        self::assertSame(['data' => ['addBrainFilterRule' => [
            'rule' => FilterRuleFixture::shown(),
            'actionId' => self::ACTION,
            'settled' => 3,
            'userErrors' => [],
        ]]], Responses::json($answer));
    }

    /** @return iterable<string, array{object, array<string, mixed>}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('sender', 'is not an address'),
            ['path' => ['input', 'sender'], 'code' => 'INVALID_VALUE', 'message' => 'sender is not an address'],
        ];
        yield 'an equal rule kept' => [
            new RuleExists(FilterRuleFixture::mail()),
            [
                'path' => null,
                'code' => 'FILTER_RULE_EXISTS',
                'message' => 'A filter rule for the same service, kind, sender and subject exists already:'
                    . ' ' . FilterRuleFixture::ID . ' (keep mail from @example.com with "Receipt" in the subject).',
            ],
        ];
        yield 'a row changed meanwhile' => [
            new ChangedMeanwhile([]),
            [
                'path' => null,
                'code' => 'CHANGED_MEANWHILE',
                'message' => 'Something it changes was changed meanwhile: read it again and try again.',
            ],
        ];
    }

    /** @param array<string, mixed> $userError */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, array $userError): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => [
                'service' => 'mail',
                'kind' => 'MAIL',
                'sender' => 'x@example.com',
                'keep' => true,
                'reason' => 'r',
            ]]),
            [AddFilterRule::class => StandIn::giving($refusal)],
        );

        self::assertSame(['data' => ['addBrainFilterRule' => [
            'rule' => null,
            'actionId' => null,
            'settled' => 0,
            'userErrors' => [$userError],
        ]]], Responses::json($answer));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        $answer = GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => [
                'service' => 'mail',
                'kind' => 'MAIL',
                'sender' => 'x@example.com',
                'keep' => true,
                'reason' => 'r',
            ]]),
            [AddFilterRule::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'AddFilterRule'))],
        );

        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    private static function added(): FilterRuleChanged
    {
        $action = Id::from(self::ACTION);

        return new FilterRuleChanged(
            FilterRuleFixture::mail(),
            $action instanceof Id ? $action : throw new RuntimeException('no id'),
            3,
        );
    }
}
