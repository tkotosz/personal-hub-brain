<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\ApproveGuidance\ApproveGuidance;
use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.approveBrainGuidance`: only the admin app is the owner; the result and refusals. */
final class ApproveBrainGuidanceMutationTest extends TestCase
{
    private const string MUTATION = 'mutation($input: ApproveBrainGuidanceInput!) {'
        . ' approveBrainGuidance(input: $input) { guidance ' . GuidanceFixture::FIELDS
        . ' userErrors { path code message } } }';

    /** @return iterable<string, array{array<string, string>, Maker}> */
    public static function clients(): iterable
    {
        yield 'the admin app' => [['x-hub-client' => 'admin-app'], Maker::Owner];
        yield 'claude' => [['x-hub-client' => 'claude'], Maker::Claude];
        yield 'chatgpt' => [['x-hub-client' => 'chatgpt'], Maker::ChatGpt];
        yield 'gemini' => [['x-hub-client' => 'gemini'], Maker::Gemini];
        yield 'muse' => [['x-hub-client' => 'muse'], Maker::Muse];
        yield 'automations' => [['x-hub-client' => 'automations'], Maker::Automations];
        yield 'an unknown client' => [['x-hub-client' => 'someone'], Maker::System];
        yield 'none named' => [[], Maker::System];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('clients')]
    public function testTheCommandIsTheOwnersOnlyFromTheAdminApp(array $headers, Maker $maker): void
    {
        $stand = StandIn::giving(GuidanceFixture::skill());

        GraphQLPort::send(GraphQLPort::query(
            self::MUTATION,
            ['input' => ['memoryId' => GuidanceFixture::ID, 'digest' => 'abc']],
            $headers,
        ), [ApproveGuidance::class => $stand]);

        self::assertEquals(new GuidanceToApprove(new By($maker), GuidanceFixture::ID, 'abc'), $stand->received());
    }

    public function testWhatIsInForceIsAnswered(): void
    {
        self::assertSame(
            ['guidance' => GuidanceFixture::shown(), 'userErrors' => []],
            self::answer(GuidanceFixture::skill()),
        );
    }

    /** @return iterable<string, array{object, list<string>|null, string, string}> */
    public static function refusals(): iterable
    {
        $memory = GuidanceFixture::skill()->guidance->memory;
        $id = GuidanceFixture::ID;
        yield 'not the owner' => [
            new OnlyTheOwner(), null, 'ONLY_THE_OWNER',
            'Only the owner decides what is in force, in the admin app.',
        ];
        yield 'a value that cannot be' => [
            new InvalidValue('memory', 'is not a memory'), ['input', 'memoryId'], 'INVALID_VALUE',
            'memoryId is not a memory',
        ];
        yield 'not guidance' => [new NotFound('guidance', $id), null, 'NOT_FOUND', "There is no guidance {$id}."];
        yield 'a deleted memory' => [
            new MemoryIsDeleted($memory), null, 'MEMORY_DELETED',
            "The memory {$id} is deleted: nothing of it changes until it is restored.",
        ];
        yield 'another text by now' => [
            new TextChanged($memory), ['input', 'digest'], 'TEXT_CHANGED',
            "The memory {$id} says something else by now: read it again.",
        ];
        yield 'a name taken' => [
            new SkillNameTaken('tea', $memory), null, 'SKILL_NAME_TAKEN', "Another skill is called \"tea\": {$id}.",
        ];
        yield 'too many rules' => [
            new TooManyRules(20_001, 20_000), null, 'TOO_MANY_RULES',
            'The rules would be 20001 characters together, at most 20000 are allowed: shorten or'
                . ' remove some first.',
        ];
    }

    /** @param list<string>|null $path */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, ?array $path, string $code, string $message): void
    {
        self::assertSame([
            'guidance' => null,
            'userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]],
        ], self::answer($refusal));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        self::assertNull(self::answer(new BrokenPipe(new RuntimeException('down'), 'ApproveGuidance')));
    }

    private static function answer(object $given): mixed
    {
        $json = Responses::json(GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['memoryId' => GuidanceFixture::ID, 'digest' => 'abc']]),
            [ApproveGuidance::class => StandIn::giving($given)],
        ));
        self::assertIsArray($json);
        $data = $json['data'] ?? null;
        self::assertSame(!is_array($data), isset($json['errors']));

        return is_array($data) ? $data['approveBrainGuidance'] ?? null : null;
    }
}
