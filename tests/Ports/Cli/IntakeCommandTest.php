<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use App\Presentation\Cli\Intake\RunIntake;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Message;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/** A port test of `brain:intake`: the use case run for every waiting candidate, its summary told, a failure failing. */
final class IntakeCommandTest extends TestCase
{
    public function testTheRunsSummaryIsTold(): void
    {
        $process = StandIn::giving(new IntakeRun(12, ['keep' => 10, 'hold' => 2]));

        $outcome = self::intake($process);

        self::assertInstanceOf(CandidatesToProcess::class, $process->received());
        self::assertSame(Outcome::SUCCESS, $outcome->code);
        self::assertSame([['12 in: 10 kept, 2 held']], self::texts($outcome));
    }

    public function testACandidateThatFailedFailsTheCommand(): void
    {
        $outcome = self::intake(StandIn::giving(new IntakeRun(2, ['keep' => 1, 'failed' => 1], 'The memory is wrong')));

        self::assertSame(Outcome::FAILURE, $outcome->code);
        self::assertSame([['2 in: 1 kept, 1 failed; the first: The memory is wrong']], self::texts($outcome));
    }

    public function testNothingWaitingIsTold(): void
    {
        self::assertSame([['nothing waiting']], self::texts(self::intake(StandIn::giving(new IntakeRun()))));
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $this->expectException(RuntimeException::class);

        self::intake(StandIn::giving(new BrokenPipe(new RuntimeException('database down'), 'Process')));
    }

    private static function intake(StandIn $process): Outcome
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([ProcessCandidates::class => $process]),
        ]);

        return $container->get(RunIntake::class)(new NoInput());
    }

    /** @return list<list<string>> */
    private static function texts(Outcome $outcome): array
    {
        return array_map(static fn (Message $message): array => $message->lines, $outcome->messages);
    }
}
