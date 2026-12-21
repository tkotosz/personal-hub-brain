<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\AnswerProposal;

use App\Application\AnswerProposal\AnswerProposal;
use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\RememberAnswer;
use App\Application\AnswerProposal\Remembered;
use App\Application\ProcessCandidates\Data\CandidatesToProcess;
use App\Application\ProcessCandidates\ProcessCandidates;
use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Application\ProposeMemory\ProposeMemory;
use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\RememberBy;
use App\Domain\Memory\Maker;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Pipelines;

/** The edge of AnswerProposal to what remembers an answer: what it is asked to remember, and only after the answer is carried out. */
final class AnswerRemembersTest extends TestCase
{
    public function testTheAnswerIsRememberedAfterItIsCarriedOutWithWhatWasAsked(): void
    {
        $spy = new class implements RememberAnswer {
            /** @var list<array{string, string, bool, RememberBy, ?string, Maker}> */
            public array $calls = [];

            public function remember(
                Candidate $candidate,
                bool $keep,
                RememberBy $by,
                ?string $subject,
                By $caller,
            ): Remembered {
                $this->calls[] = [
                    $candidate->proposalId,
                    $candidate->state->value,
                    $keep,
                    $by,
                    $subject,
                    $caller->maker,
                ];

                return new Remembered(null, 3);
            }
        };
        $pipelines = TestContainer::create([RememberAnswer::class => $spy])->get(Pipelines::class);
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

        $answered = $pipelines->run(
            AnswerProposal::class,
            new ProposalAnswer(new By(Maker::Claude), 'p-1', 1, 'domain', ' invoice '),
        );

        self::assertInstanceOf(Answered::class, $answered);
        self::assertSame(3, $answered->settled);
        self::assertSame([['p-1', 'decided', false, RememberBy::Domain, 'invoice', Maker::Claude]], $spy->calls);
    }

    public function testNothingIsAskedToRememberWhenTheAnswerIsNotToBeRemembered(): void
    {
        $spy = new class implements RememberAnswer {
            public int $calls = 0;

            public function remember(
                Candidate $candidate,
                bool $keep,
                RememberBy $by,
                ?string $subject,
                By $caller,
            ): Remembered {
                $this->calls++;

                return new Remembered(null, 0);
            }
        };
        $pipelines = TestContainer::create([RememberAnswer::class => $spy])->get(Pipelines::class);
        $pipelines->run(ProposeMemory::class, new MemoryProposal(
            'p-1',
            'mail',
            'm-1',
            'observed',
            'mail',
            'Your invoice',
            properties: ['from' => ['address' => 'billing@example.com']],
        ));
        $pipelines->run(ProcessCandidates::class, new CandidatesToProcess());

        $pipelines->run(AnswerProposal::class, new ProposalAnswer(new By(Maker::Owner), 'p-1', 0));

        self::assertSame(0, $spy->calls);
    }
}
