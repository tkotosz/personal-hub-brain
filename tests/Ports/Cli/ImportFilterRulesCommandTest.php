<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\ImportFilterRules\Data\RulesToImport;
use App\Application\ImportFilterRules\Error\RulesRefused;
use App\Application\ImportFilterRules\ImportFilterRules;
use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\ChangedMeanwhile;
use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use App\Presentation\Cli\ImportFilterRules\ImportFilterRulesInput;
use App\Presentation\Cli\ImportFilterRules\RunImportFilterRules;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Message;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

use function Safe\file_put_contents;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * A port test of `brain:import-filter-rules`: the file read into the use case's command (by the
 * system, the dry run given), a file that can't be read refused as the command used wrongly, and
 * each result and refusal told.
 */
final class ImportFilterRulesCommandTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'brain-rules');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testTheFileIsTheCommand(): void
    {
        file_put_contents($this->file, '[{"id": "r1", "action": "keep"}, {"id": "r2", "subject": null}]');
        $import = StandIn::giving(new FilterRulesImported(2, null, 0));

        $outcome = self::imported($import, new ImportFilterRulesInput($this->file, true));

        self::assertEquals(new RulesToImport(
            new By(Maker::System, 'brain:import-filter-rules'),
            [['id' => 'r1', 'action' => 'keep'], ['id' => 'r2', 'subject' => null]],
            true,
        ), $import->received());
        self::assertSame(Outcome::SUCCESS, $outcome->code);
    }

    /** @return iterable<string, array{string}> */
    public static function filesNotRight(): iterable
    {
        yield 'no JSON' => ['[{"id": '];
        yield 'an object, not a list' => ['{"id": "r1"}'];
        yield 'a row that is no object' => ['[[1, 2]]'];
        yield 'a row that is text' => ['["r1"]'];
    }

    #[DataProvider('filesNotRight')]
    public function testAFileNotRightIsTheCommandUsedWrongly(string $content): void
    {
        file_put_contents($this->file, $content);
        $import = StandIn::giving(new FilterRulesImported(0, null, 0));

        $outcome = self::imported($import, new ImportFilterRulesInput($this->file));

        self::assertSame(Outcome::INVALID, $outcome->code, 'refused before the use case, which would succeed');
    }

    public function testAFileThatIsNotThereIsTheCommandUsedWrongly(): void
    {
        $outcome = self::imported(StandIn::giving(null), new ImportFilterRulesInput('/nowhere/rules.json'));

        self::assertSame(Outcome::INVALID, $outcome->code);
    }

    /** @return iterable<string, array{mixed, int, string}> */
    public static function results(): iterable
    {
        yield 'imported' => [
            new FilterRulesImported(2, self::id(), 3),
            Outcome::SUCCESS,
            'Imported 2 filter rules as action 01a20e66-74dc-7c08-bbe1-507e47e85ecc; 3 held proposals decided.',
        ];
        yield 'checked' => [
            new FilterRulesImported(2, null, 0),
            Outcome::SUCCESS,
            'Dry run: 2 filter rules would be imported; nothing recorded.',
        ];
        yield 'rules not right' => [
            new RulesRefused(['rules[0].action is not keep or forget', 'rules[2] is a rule kept already']),
            Outcome::FAILURE,
            'Nothing imported: rules[0].action is not keep or forget; rules[2] is a rule kept already',
        ];
        yield 'changed meanwhile' => [new ChangedMeanwhile([]), Outcome::FAILURE, 'Changed meanwhile: '];
    }

    #[DataProvider('results')]
    public function testEachResultIsTold(mixed $result, int $code, string $told): void
    {
        file_put_contents($this->file, '[]');

        $outcome = self::imported(StandIn::giving($result), new ImportFilterRulesInput($this->file));

        self::assertSame($code, $outcome->code);
        self::assertSame(
            [[$told]],
            array_map(static fn (Message $message): array => $message->lines, $outcome->messages),
        );
    }

    public function testAStoreThatIsDownIsThrown(): void
    {
        file_put_contents($this->file, '[]');
        $this->expectException(RuntimeException::class);

        self::imported(
            StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'ImportFilterRules')),
            new ImportFilterRulesInput($this->file),
        );
    }

    private static function imported(StandIn $import, ImportFilterRulesInput $input): Outcome
    {
        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ImportFilterRules::class => $import]),
        ])->get(RunImportFilterRules::class)($input);
    }

    private static function id(): Id
    {
        $id = Id::from('01a20e66-74dc-7c08-bbe1-507e47e85ecc');

        return $id instanceof Id ? $id : throw new RuntimeException('no id');
    }
}
