<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Propose;

use App\Application\DryRunProposal\DryRunProposal;
use App\Application\GetProposal\Data\WhichProposal;
use App\Application\GetProposal\GetProposal;
use App\Application\Intake\IntakeRun;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\Error\ProposalIdTaken;
use App\Application\ProposeMemory\ProposeMemory;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Intake\Outcome as IntakeOutcome;
use App\Domain\Memory\InvalidValue;
use RuntimeException;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The file's proposals each proposed (a line already proposed with the same contents is already
 * there), then the intake decides what waits, so the command ends with everything decided. A
 * dry run classifies every line and writes nothing. A refused line is told with its number and
 * does not stop the others; the command then fails.
 */
final readonly class RunPropose
{
    /** How many refused lines are told one by one. */
    private const int TOLD = 5;

    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(ProposeInput $input): Outcome
    {
        $lines = ProposalLines::in($input->file);
        if (is_string($lines)) {
            return Outcome::invalid(['file' => $lines]);
        }
        $proposed = 0;
        $already = 0;
        $refused = [];
        $would = [];
        foreach ($lines as $number => $line) {
            if (is_string($line)) {
                $refused[] = "line {$number} {$line}";
                continue;
            }
            $result = $input->dryRun ? $this->classify($line) : $this->propose($line);
            if (is_string($result)) {
                $refused[] = "line {$number}: {$result}";
            } elseif ($result instanceof IntakeOutcome) {
                $would[$result->value] = ($would[$result->value] ?? 0) + 1;
            } elseif ($result) {
                $already++;
            } else {
                $proposed++;
            }
        }
        if ($input->dryRun) {
            return self::told($refused, [self::dryRun(count($lines), $would)], false);
        }
        [$failed, $intake] = $this->intake();

        return self::told(
            $refused,
            ["Proposed {$proposed}, already there {$already}, refused " . count($refused) . '.'],
            $failed,
            $intake,
        );
    }

    /** @return string|bool the problem with the line, or whether it was already there */
    private function propose(MemoryProposal $proposal): string|bool
    {
        $before = $this->pipelines->run(GetProposal::class, new WhichProposal($proposal->proposalId));
        $receipt = $this->pipelines->run(ProposeMemory::class, $proposal);

        return match (true) {
            $receipt instanceof Candidate => $before instanceof Candidate,
            $receipt instanceof InvalidValue => "{$receipt->field} {$receipt->problem}",
            $receipt instanceof ProposalIdTaken => "the proposal id \"{$receipt->proposalId}\" was already used with"
                . ' other contents',
            $receipt instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be kept',
                0,
                $receipt->exception,
            ),
        };
    }

    private function classify(MemoryProposal $proposal): string|IntakeOutcome
    {
        $decision = $this->pipelines->run(DryRunProposal::class, $proposal);

        return match (true) {
            $decision instanceof Decision => $decision->outcome,
            $decision instanceof InvalidValue => "{$decision->field} {$decision->problem}",
            $decision instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be checked',
                0,
                $decision->exception,
            ),
        };
    }

    /** @return array{bool, string} whether a candidate failed, and the intake's summary */
    private function intake(): array
    {
        $run = $this->pipelines->run(ProcessCandidates::class, new CandidatesToProcess());
        if (!$run instanceof IntakeRun) {
            throw new RuntimeException('The intake could not run', 0, $run->exception);
        }

        return $run->failed() === 0
            ? [false, "Intake: {$run->summary()}"]
            : [true, "Intake: {$run->summary()}; the first: {$run->firstError}"];
    }

    /** @param array<string, int> $would the lines by the outcome they would end in */
    private static function dryRun(int $lines, array $would): string
    {
        $ends = [];
        foreach (IntakeOutcome::cases() as $outcome) {
            if (($would[$outcome->value] ?? 0) > 0) {
                $ends[] = "{$would[$outcome->value]} {$outcome->done()}";
            }
        }

        return "Dry run, nothing written: {$lines} lines checked; "
            . ($ends === [] ? 'none would be proposed' : 'they would end: ' . implode(', ', $ends)) . '.';
    }

    /**
     * The command's answer: the counts, the refused lines (the first few), the intake's summary; a
     * failure when a line was refused or a candidate failed.
     *
     * @param list<string> $refused
     * @param list<string> $counts
     */
    private static function told(array $refused, array $counts, bool $failed, ?string $intake = null): Outcome
    {
        $told = array_slice($refused, 0, self::TOLD);
        $more = count($refused) - count($told);
        $lines = [...$counts, ...$told, ...($more > 0 ? ["… and {$more} more refused"] : []),
            ...($intake === null ? [] : [$intake])];

        return $refused === [] && !$failed ? Outcome::success(...$lines) : Outcome::failure(...$lines);
    }
}
