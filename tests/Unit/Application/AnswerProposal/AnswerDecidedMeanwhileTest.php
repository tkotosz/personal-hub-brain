<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\AnswerProposal;

use App\Application\AnswerProposal\AnswerProposal;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\ProposeMemory;
use App\Application\Shared\Data\By;
use App\Domain\ChangeLog\Table;
use App\Domain\Intake\Atomically;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\CandidateState;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Maker;
use App\Domain\Memory\MemoryStore;
use App\Infrastructure\Memory\InMemoryCandidates;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;

/**
 * The edge of AnswerProposal to the candidates' store: an answer to a proposal that another answer
 * decided after this one read it is refused, and writes nothing.
 */
final class AnswerDecidedMeanwhileTest extends TestCase
{
    public function testAnAnswerToAProposalDecidedMeanwhileIsRefusedAndWritesNothing(): void
    {
        $candidates = new InMemoryCandidates();
        $memories = new InMemoryMemoryStore();
        $elsewhere = new class implements Atomically {
            /** @var null|callable(): void */
            public $meanwhile;

            public function run(callable $work): mixed
            {
                if ($this->meanwhile !== null) {
                    ($this->meanwhile)();
                    $this->meanwhile = null;
                }

                return $work();
            }
        };
        $container = TestContainer::create([
            InMemoryCandidates::class => $candidates,
            Candidates::class => $candidates,
            InMemoryMemoryStore::class => $memories,
            MemoryStore::class => $memories,
            Atomically::class => $elsewhere,
        ]);
        $pipelines = $container->get(Pipelines::class);
        $pipelines->run(ProposeMemory::class, new MemoryProposal(
            'p-1',
            'mail',
            'm-1',
            'observed',
            'mail',
            'Your invoice',
            properties: ['from' => ['address' => 'billing@example.com']],
            smallCopy: ['subject' => 'Your invoice'],
        ));
        $pipelines->run(ProcessCandidates::class, new CandidatesToProcess());
        $held = $candidates->byProposalId('p-1');
        self::assertSame(CandidateState::Held, $held?->state);
        // another answer forgets the proposal after this one has read it as held
        $elsewhere->meanwhile = static function () use ($candidates, $held): void {
            $candidates->save($held->decided(Decision::forget(['forgotten by choice']), $held->arrivedAt, null, null));
        };

        $refused = $pipelines->run(
            AnswerProposal::class,
            new ProposalAnswer(new By(Maker::Owner), 'p-1', 0, null, null),
        );

        self::assertInstanceOf(NotHeld::class, $refused);
        self::assertSame(CandidateState::Decided, $refused->state);
        self::assertSame([], $memories->table(Table::Memories), 'keep was not carried out');
        self::assertSame('forget', $candidates->byProposalId('p-1')?->decision?->outcome->value);
    }
}
