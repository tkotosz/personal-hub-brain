<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http\GraphQL;

use App\Application\SaveGuidance\Data\GuidanceSaved;
use App\Application\SaveGuidance\Data\GuidanceToSave;
use App\Application\SaveGuidance\Error\HasAnotherRole;
use App\Application\SaveGuidance\Error\SeveralNotes;
use App\Application\SaveGuidance\SaveGuidance;
use App\Application\Shared\Data\By;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\SkillNameTaken;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Guidance\Role;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/** Port test of `Mutation.saveBrainGuidance`: the input as the command by the caller, the result and refusals. */
final class SaveBrainGuidanceMutationTest extends TestCase
{
    private const string ACTION = '00000000-0000-7000-8000-000000000009';
    private const string MUTATION = 'mutation($input: SaveBrainGuidanceInput!) { saveBrainGuidance(input: $input) {'
        . ' guidance ' . GuidanceFixture::FIELDS . ' actionId userErrors { path code message } } }';

    public function testTheInputIsTheCommandByTheCaller(): void
    {
        $stand = StandIn::giving(self::saved(null));

        GraphQLPort::send(GraphQLPort::query(self::MUTATION, ['input' => [
            'role' => 'SKILL',
            'memoryId' => GuidanceFixture::ID,
            'name' => 'tea',
            'appliesWhen' => 'making tea',
            'why' => 'guests',
            'text' => 'Warm the pot.',
            'origin' => 'the owner said so',
        ]], ['x-hub-client' => 'claude']), [SaveGuidance::class => $stand]);

        self::assertEquals(new GuidanceToSave(
            new By(Maker::Claude),
            Role::Skill,
            GuidanceFixture::ID,
            'tea',
            'making tea',
            'guests',
            'Warm the pot.',
            'the owner said so',
        ), $stand->received());
    }

    public function testWhatIsLeftOutIsNotGiven(): void
    {
        $stand = StandIn::giving(self::saved(null));

        GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['role' => 'CORE']]),
            [SaveGuidance::class => $stand],
        );

        self::assertEquals(
            new GuidanceToSave(new By(Maker::Owner), Role::Core, null, null, null, null, null, null),
            $stand->received(),
        );
    }

    public function testWhatWasSavedAndItsActionAreAnswered(): void
    {
        self::assertSame(
            ['guidance' => GuidanceFixture::shown(), 'actionId' => self::ACTION, 'userErrors' => []],
            self::answer(self::saved(self::ACTION)),
        );
        self::assertSame(
            ['guidance' => GuidanceFixture::shown(), 'actionId' => null, 'userErrors' => []],
            self::answer(self::saved(null)),
        );
    }

    /** @return iterable<string, array{object, list<string>|null, string, string}> */
    public static function refusals(): iterable
    {
        $skill = GuidanceFixture::skill()->guidance;
        $id = GuidanceFixture::ID;
        yield 'a value that cannot be' => [
            new InvalidValue('applies_when', 'is needed'),
            ['input', 'appliesWhen'], 'INVALID_VALUE', 'appliesWhen is needed',
        ];
        yield 'no such memory' => [new NotFound('memory', $id), null, 'NOT_FOUND', "There is no memory {$id}."];
        yield 'a deleted memory' => [
            new MemoryIsDeleted($skill->memory), null, 'MEMORY_DELETED',
            "The memory {$id} is deleted: nothing of it changes until it is restored.",
        ];
        yield 'another role' => [
            new HasAnotherRole($skill), ['input', 'role'], 'HAS_ANOTHER_ROLE',
            "The memory {$id} is saved as skill guidance already: the owner removes it there first.",
        ];
        yield 'several notes' => [
            new SeveralNotes($skill->memory, 2), ['input', 'text'], 'SEVERAL_NOTES',
            "The memory {$id} has 2 notes, which are its text together: change them one by one.",
        ];
        yield 'a name taken' => [
            new SkillNameTaken('tea', $skill->memory), null, 'SKILL_NAME_TAKEN',
            "Another skill is called \"tea\": {$id}.",
        ];
        yield 'changed meanwhile' => [
            new ChangedMeanwhile([]), null, 'CHANGED_MEANWHILE',
            'Something it changes was changed meanwhile: read it again and try again.',
        ];
    }

    /** @param list<string>|null $path */
    #[DataProvider('refusals')]
    public function testARefusalIsAUserError(object $refusal, ?array $path, string $code, string $message): void
    {
        self::assertSame([
            'guidance' => null,
            'actionId' => null,
            'userErrors' => [['path' => $path, 'code' => $code, 'message' => $message]],
        ], self::answer($refusal));
    }

    public function testAStoreThatIsDownIsAGraphQLError(): void
    {
        self::assertNull(self::answer(new BrokenPipe(new RuntimeException('down'), 'SaveGuidance')));
    }

    private static function answer(object $given): mixed
    {
        $json = Responses::json(GraphQLPort::send(
            GraphQLPort::query(self::MUTATION, ['input' => ['role' => 'CORE']]),
            [SaveGuidance::class => StandIn::giving($given)],
        ));
        self::assertIsArray($json);
        $data = $json['data'] ?? null;
        self::assertSame(!is_array($data), isset($json['errors']));

        return is_array($data) ? $data['saveBrainGuidance'] ?? null : null;
    }

    private static function saved(?string $action): GuidanceSaved
    {
        $id = $action === null ? null : Id::from($action);

        return new GuidanceSaved(
            GuidanceFixture::skill(),
            $id instanceof InvalidValue ? throw new RuntimeException('no id') : $id,
        );
    }
}
