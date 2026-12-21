<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\DryRunProposal\DryRunProposal;
use App\Application\GetProposal\Data\WhichProposal;
use App\Application\GetProposal\GetProposal;
use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\ProcessCandidates;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\ProposeMemory\ProposeMemory;
use App\Application\Shared\Error\NotFound;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Change;
use App\Domain\Intake\Decision;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Mind;
use App\Presentation\Cli\Propose\ProposeInput;
use App\Presentation\Cli\Propose\RunPropose;
use App\Tests\Support\TestRows;
use App\Tests\TestContainer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Safe\DateTimeImmutable;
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
 * A port test of `brain:propose`: each line of the file made into the use case's proposal (enum
 * values lowercased, the source and the shape unpacked), each receipt and refusal counted and told,
 * the intake run after the proposals, a dry run only classifying.
 */
final class ProposeCommandTest extends TestCase
{
    private const string ACTIVITY = '{"proposalId": "p-1", "source": {"service": "activities", "recordId": "ride-1"},'
        . ' "change": "OBSERVED", "kind": "ACTIVITY", "title": "Morning ride", "happenedFrom": "2026-12-20T08:00:00Z",'
        . ' "happenedShape": {"type": "Point", "coordinates": [19.04, 47.5]}, "properties": {"sport": "cycling"},'
        . ' "smallCopy": {"sport": "cycling"}, "aliases": ["the usual loop"], "evidence": "felt good"}';

    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'brain-propose');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testALineIsTheProposalAsGraphQLTakesIt(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");
        $propose = StandIn::giving(self::receipt());

        self::propose($this->file, false, [
            ProposeMemory::class => $propose,
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
            ProcessCandidates::class => StandIn::giving(new IntakeRun()),
        ]);

        self::assertEquals(new MemoryProposal(
            'p-1',
            'activities',
            'ride-1',
            'observed',
            'activity',
            'Morning ride',
            '2026-12-20T08:00:00Z',
            null,
            '{"type":"Point","coordinates":[19.04,47.5]}',
            ['sport' => 'cycling'],
            ['sport' => 'cycling'],
            ['the usual loop'],
            'felt good',
        ), $propose->received());
    }

    public function testWhatIsProposedIsCountedAndTheIntakeRunsAfter(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n\n" . str_replace('p-1', 'p-2', self::ACTIVITY) . "\n");

        $outcome = self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(self::receipt()),
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
            ProcessCandidates::class => StandIn::giving(new IntakeRun(2, ['keep' => 2])),
        ]);

        self::assertSame(Outcome::SUCCESS, $outcome->code);
        self::assertSame([['Proposed 2, already there 0, refused 0.', 'Intake: 2 in: 2 kept']], self::texts($outcome));
    }

    public function testAProposalThatWasThereBeforeIsAlreadyThere(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");

        $outcome = self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(self::receipt()),
            GetProposal::class => StandIn::giving(self::receipt()),
            ProcessCandidates::class => StandIn::giving(new IntakeRun()),
        ]);

        self::assertSame(Outcome::SUCCESS, $outcome->code);
        self::assertSame(
            [['Proposed 0, already there 1, refused 0.', 'Intake: nothing waiting']],
            self::texts($outcome),
        );
    }

    public function testALineRefusedIsToldWithItsNumberAndTheOthersGoOn(): void
    {
        file_put_contents($this->file, "not json\n" . self::ACTIVITY . "\n"
            . '{"proposalId": 5, "source": {"service": "notes", "recordId": "n-1"}, "change": "OBSERVED",'
            . ' "kind": "NOTE"}' . "\n"
            . '[1, 2]' . "\n" . '{"proposalId": "p-9", "source": [1], "change": "OBSERVED", "kind": "NOTE"}' . "\n"
            . '{"proposalId": "p-8", "source": {"service": "notes", "recordId": "n-1"}, "change": "OBSERVED",'
            . ' "kind": "NOTE", "title": 3}' . "\n"
            . '{"proposalId": "p-7", "source": {"service": "notes", "recordId": "n-1"}, "change": "OBSERVED"}' . "\n");

        $outcome = self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(self::receipt()),
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
            ProcessCandidates::class => StandIn::giving(new IntakeRun(1, ['keep' => 1])),
        ]);

        self::assertSame(Outcome::FAILURE, $outcome->code);
        $lines = self::texts($outcome)[0];
        self::assertSame('Proposed 1, already there 0, refused 6.', $lines[0]);
        self::assertStringStartsWith('line 1 is no JSON: ', $lines[1]);
        self::assertSame('line 3 proposalId is missing or is not text', $lines[2]);
        self::assertSame('line 4 is not a JSON object', $lines[3]);
        self::assertSame('line 5 source is not an object with service and recordId', $lines[4]);
        self::assertSame('line 6 title is not text', $lines[5]);
        self::assertSame('… and 1 more refused', $lines[6]);
        self::assertSame('Intake: 1 in: 1 kept', $lines[7]);
    }

    /** @return iterable<string, array{object, string}> */
    public static function refusals(): iterable
    {
        yield 'a value that cannot be' => [
            new InvalidValue('properties', 'of an activity need its sport'),
            'line 1: properties of an activity need its sport',
        ];
        yield 'a proposal id used with other contents' => [
            new ProposalIdTaken('p-1'),
            'line 1: the proposal id "p-1" was already used with other contents',
        ];
    }

    #[DataProvider('refusals')]
    public function testAProposalRefusedByTheUseCaseIsTold(object $refusal, string $told): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");

        $outcome = self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving($refusal),
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
            ProcessCandidates::class => StandIn::giving(new IntakeRun()),
        ]);

        self::assertSame(Outcome::FAILURE, $outcome->code);
        self::assertSame([[
            'Proposed 0, already there 0, refused 1.',
            $told,
            'Intake: nothing waiting',
        ]], self::texts($outcome));
    }

    public function testACandidateThatFailedFailsTheCommand(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");

        $outcome = self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(self::receipt()),
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
            ProcessCandidates::class => StandIn::giving(new IntakeRun(1, ['failed' => 1], 'The memory is wrong')),
        ]);

        self::assertSame(Outcome::FAILURE, $outcome->code);
        self::assertSame([[
            'Proposed 1, already there 0, refused 0.',
            'Intake: 1 in: 1 failed; the first: The memory is wrong',
        ]], self::texts($outcome));
    }

    public function testADryRunOnlyClassifiesAndRunsNeitherTheProposalNorTheIntake(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n" . str_replace('p-1', 'p-2', self::ACTIVITY) . "\n");
        $dry = StandIn::giving(Decision::hold('no rule', [Decision::keep(['k'])]));

        $outcome = self::propose($this->file, true, [
            DryRunProposal::class => $dry,
            ProposeMemory::class => StandIn::giving(null),
            ProcessCandidates::class => StandIn::giving(null),
        ]);

        self::assertSame(Outcome::SUCCESS, $outcome->code);
        self::assertSame(
            [['Dry run, nothing written: 2 lines checked; they would end: 2 held.']],
            self::texts($outcome),
        );
        self::assertEquals(new MemoryProposal(
            'p-2',
            'activities',
            'ride-1',
            'observed',
            'activity',
            'Morning ride',
            '2026-12-20T08:00:00Z',
            null,
            '{"type":"Point","coordinates":[19.04,47.5]}',
            ['sport' => 'cycling'],
            ['sport' => 'cycling'],
            ['the usual loop'],
            'felt good',
        ), $dry->received());
    }

    public function testADryRunTellsTheLinesRefused(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");

        $outcome = self::propose($this->file, true, [
            DryRunProposal::class => StandIn::giving(new InvalidValue('properties', 'of an activity need its sport')),
        ]);

        self::assertSame(Outcome::FAILURE, $outcome->code);
        self::assertSame([[
            'Dry run, nothing written: 1 lines checked; none would be proposed.',
            'line 1: properties of an activity need its sport',
        ]], self::texts($outcome));
    }

    public function testAFileThatCannotBeReadIsTheCommandUsedWrongly(): void
    {
        self::assertSame(Outcome::INVALID, self::propose('/nowhere/brain-propose.jsonl', false, [])->code);
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");
        $this->expectException(RuntimeException::class);

        self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'Propose')),
            GetProposal::class => StandIn::giving(new NotFound('proposal', 'p-1')),
        ]);
    }

    public function testTheProposalIdIsLookedUpBeforeProposing(): void
    {
        file_put_contents($this->file, self::ACTIVITY . "\n");
        $get = StandIn::giving(new NotFound('proposal', 'p-1'));

        self::propose($this->file, false, [
            ProposeMemory::class => StandIn::giving(self::receipt()),
            GetProposal::class => $get,
            ProcessCandidates::class => StandIn::giving(new IntakeRun()),
        ]);

        self::assertEquals(new WhichProposal('p-1'), $get->received());
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function propose(string $file, bool $dryRun, array $standIns): Outcome
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);

        return $container->get(RunPropose::class)(new ProposeInput($file, $dryRun));
    }

    private static function receipt(): Candidate
    {
        return Candidate::arrived(
            TestRows::id('00000000-0000-7000-8000-000000000001'),
            Mind::Owner,
            'p-1',
            'activities',
            'ride-1',
            new CandidateMessage(
                Change::Observed,
                Kind::Activity,
                'Morning ride',
                null,
                null,
                null,
                ['sport' => 'cycling'],
                'hub://activities/ride-1',
                [],
                [],
                null,
            ),
            'hash',
            new DateTimeImmutable('2026-12-20T08:00:00Z'),
        );
    }

    /** @return list<list<string>> */
    private static function texts(Outcome $outcome): array
    {
        return array_map(static fn (Message $message): array => $message->lines, $outcome->messages);
    }
}
