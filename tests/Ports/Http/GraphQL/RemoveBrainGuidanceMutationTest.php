<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\RemoveGuidance\Data\GuidanceRemoved;
use App\Application\RemoveGuidance\Data\GuidanceToRemove;
use App\Application\RemoveGuidance\RemoveGuidance;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.removeBrainGuidance`: only the admin app is the owner; the memory it was, or a refusal. */
final class RemoveBrainGuidanceMutationTest extends TestCase
{
    private const string MUTATION = 'mutation($input: RemoveBrainGuidanceInput!) {'
        . ' removeBrainGuidance(input: $input) { memoryId userErrors { path code message } } }';

    /** @return iterable<string, array{array<string, string>, Maker}> */
    public static function clients(): iterable
    {
        yield 'the admin app' => [['x-hub-client' => 'admin-app'], Maker::Owner];
        yield 'claude' => [['x-hub-client' => 'claude'], Maker::Claude];
        yield 'chatgpt' => [['x-hub-client' => 'chatgpt'], Maker::ChatGpt];
        yield 'gemini' => [['x-hub-client' => 'gemini'], Maker::Gemini];
        yield 'muse' => [['x-hub-client' => 'muse'], Maker::Muse];
        yield 'none named' => [[], Maker::System];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('clients')]
    public function testTheCommandIsTheOwnersOnlyFromTheAdminApp(array $headers, Maker $maker): void
    {
        $stand = StandIn::giving(new GuidanceRemoved(GuidanceFixture::skill()->guidance->memory));

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['memoryId' => GuidanceFixture::ID]], $headers),
            [RemoveGuidance::class => $stand],
        );

        self::assertEquals(new GuidanceToRemove(new By($maker), GuidanceFixture::ID), $stand->received());
    }

    /** @return iterable<string, array{object, array<string, mixed>|null}> */
    public static function results(): iterable
    {
        yield 'removed' => [
            new GuidanceRemoved(GuidanceFixture::skill()->guidance->memory),
            ['memoryId' => GuidanceFixture::ID, 'userErrors' => []],
        ];
        yield 'not the owner' => [new OnlyTheOwner(), self::refused(
            null,
            'ONLY_THE_OWNER',
            'Only the owner decides what is in force, in the admin app.',
        )];
        yield 'a value that cannot be' => [
            new InvalidValue('memory', 'is not a memory'),
            self::refused(['input', 'memoryId'], 'INVALID_VALUE', 'memoryId is not a memory'),
        ];
        yield 'not guidance' => [
            new NotFound('guidance', 'claude/x'),
            self::refused(null, 'NOT_FOUND', 'There is no guidance claude/x.'),
        ];
        yield 'a store that is down' => [new BrokenPipe(new RuntimeException('down'), 'RemoveGuidance'), null];
    }

    /** @param array<string, mixed>|null $answered null: a GraphQL error */
    #[DataProvider('results')]
    public function testTheResultIsAnswered(object $given, ?array $answered): void
    {
        $json = Responses::json(GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['memoryId' => GuidanceFixture::ID]]),
            [RemoveGuidance::class => StandIn::giving($given)],
        ));

        self::assertIsArray($json);
        self::assertSame($answered === null, isset($json['errors']));
        self::assertSame($answered, is_array($json['data'] ?? null) ? $json['data']['removeBrainGuidance'] : null);
    }

    /**
     * @param list<string>|null $path
     * @return array<string, mixed>
     */
    private static function refused(?array $path, string $code, string $message): array
    {
        return ['memoryId' => null, 'userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]]];
    }
}
