<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\Decision;
use App\Domain\Memory\Id;
use App\Domain\Memory\MemoryRef;

/** A candidate as GraphQL's `BrainProposal`: the proposal's receipt. */
final class ProposalShapes
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function of(Candidate $candidate): array
    {
        $decision = $candidate->decision;

        return [
            'proposalId' => $candidate->proposalId,
            'address' => $candidate->message->address,
            'service' => $candidate->service,
            'recordId' => $candidate->recordId,
            'change' => strtoupper($candidate->message->change->value),
            'kind' => strtoupper($candidate->message->kind->value),
            'title' => $candidate->message->title,
            'sender' => $candidate->message->sender(),
            'status' => strtoupper($candidate->state->value),
            'outcome' => $decision === null ? null : strtoupper($decision->outcome->value),
            'reasons' => $decision === null ? [] : $decision->reasons,
            'memoryId' => $candidate->memoryId === null ? null : self::memory($candidate, $candidate->memoryId),
            'choices' => $decision === null ? [] : array_map(
                static fn (Decision $choice, int $index): array => [
                    'index' => $index,
                    'outcome' => strtoupper($choice->outcome->value),
                    'memoryId' => $choice->target?->asString(),
                    'reasons' => $choice->reasons,
                ],
                $decision->choices,
                array_keys($decision->choices),
            ),
            'arrivedAt' => Shapes::time($candidate->arrivedAt),
            'decidedAt' => $candidate->decidedAt === null ? null : Shapes::time($candidate->decidedAt),
            'error' => $candidate->error,
        ];
    }

    private static function memory(Candidate $candidate, Id $id): string
    {
        return new MemoryRef($candidate->mind, $id)->asString();
    }
}
