<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\ImportMemories\Data\Imported;
use App\Application\ImportMemories\Data\RowsToImport;
use App\Application\ImportMemories\Error\AlreadyTaken;
use App\Application\ImportMemories\ImportMemories;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Presentation\Cli\Import\ImportInput;
use App\Presentation\Cli\Import\RunImport;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * A port test of `brain:import`: the file read into the use case's command (by the system, with
 * the context, reason and dry run given), a file that can't be read refused as the command used
 * wrongly, and each result and refusal told.
 */
final class ImportCommandTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'brain-import');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testTheFileIsTheCommand(): void
    {
        file_put_contents($this->file, '{"memories": [{"id": "m1"}], "links": [{"id": "l1"}]}');
        $import = StandIn::giving(new Imported(1, 0, 0, 0, 1, self::id()));

        $outcome = self::imported($import, new ImportInput($this->file, true, 'the rehearsal', 'trying it'));

        $received = $import->received();
        self::assertInstanceOf(RowsToImport::class, $received);
        self::assertSame(Maker::System, $received->by->maker);
        self::assertSame(['the rehearsal', 'trying it'], [$received->by->context, $received->by->reason]);
        self::assertSame([[['id' => 'm1']], [], [], [], [['id' => 'l1']]], [
            $received->memories,
            $received->notes,
            $received->aliases,
            $received->references,
            $received->links,
        ]);
        self::assertTrue($received->dryRun);
        self::assertSame(Outcome::SUCCESS, $outcome->code);
    }

    /** @return iterable<string, array{string}> */
    public static function filesNotRight(): iterable
    {
        yield 'no JSON' => ['{"memories": ['];
        yield 'not an object of tables' => ['[1, 2]'];
        yield 'a table it does not know' => ['{"memories": [], "reminders": []}'];
        yield 'a table that is no list' => ['{"memories": {"a": {}}}'];
        yield 'a row that is no object' => ['{"memories": [[1, 2]]}'];
    }

    #[DataProvider('filesNotRight')]
    public function testAFileNotRightIsTheCommandUsedWrongly(string $content): void
    {
        file_put_contents($this->file, $content);
        $import = StandIn::giving(new Imported(0, 0, 0, 0, 0, null));

        $outcome = self::imported($import, new ImportInput($this->file));

        self::assertSame(Outcome::INVALID, $outcome->code, 'refused before the use case, which would succeed');
    }

    public function testAFileThatIsNotThereIsTheCommandUsedWrongly(): void
    {
        $outcome = self::imported(StandIn::giving(null), new ImportInput('/nowhere/brain-import.json'));

        self::assertSame(Outcome::INVALID, $outcome->code);
    }

    /** @return iterable<string, array{mixed, int, string}> */
    public static function results(): iterable
    {
        yield 'imported' => [
            new Imported(2, 3, 1, 4, 5, self::id()),
            Outcome::SUCCESS,
            'Imported 2 memories, 3 notes, 1 aliases, 4 references, 5 links '
                . 'as action 01a20e66-74dc-7c08-bbe1-507e47e85ecc.',
        ];
        yield 'checked' => [
            new Imported(2, 3, 1, 4, 5, null),
            Outcome::SUCCESS,
            'Dry run: 2 memories, 3 notes, 1 aliases, 4 references, 5 links would be imported; nothing recorded.',
        ];
        yield 'a row not right' => [
            new InvalidValue('notes[0].text', 'is empty'),
            Outcome::FAILURE,
            'notes[0].text is empty',
        ];
        yield 'taken' => [
            new AlreadyTaken('address', 'https://example.com'),
            Outcome::FAILURE,
            'Already there: the address https://example.com',
        ];
        yield 'not there' => [
            new NotFound('memory', 'owner/01a20e66-74dc-7c08-bbe1-507e47e85ecc'),
            Outcome::FAILURE,
            'Not there: the memory owner/01a20e66-74dc-7c08-bbe1-507e47e85ecc, in the file or in the brain',
        ];
    }

    #[DataProvider('results')]
    public function testEachResultIsTold(mixed $result, int $code, string $told): void
    {
        file_put_contents($this->file, '{"memories": []}');

        $outcome = self::imported(StandIn::giving($result), new ImportInput($this->file));

        self::assertSame($code, $outcome->code);
        self::assertSame(
            [[$told]],
            array_map(static fn (Message $message): array => $message->lines, $outcome->messages),
        );
    }

    private static function imported(StandIn $import, ImportInput $input): Outcome
    {
        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ImportMemories::class => $import]),
        ])->get(RunImport::class)($input);
    }

    private static function id(): Id
    {
        $id = Id::from('01a20e66-74dc-7c08-bbe1-507e47e85ecc');

        return $id instanceof Id ? $id : throw new RuntimeException('no id');
    }
}
