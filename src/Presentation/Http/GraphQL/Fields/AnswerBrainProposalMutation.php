<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL\Fields;

use App\Application\AnswerProposal\AnswerProposal;
use App\Application\AnswerProposal\Data\Answered;
use App\Application\AnswerProposal\Data\ProposalAnswer;
use App\Application\AnswerProposal\Error\CantRemember;
use App\Application\AnswerProposal\Error\NoSuchChoice;
use App\Application\AnswerProposal\Error\NotHeld;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use App\Presentation\Http\GraphQL\Arguments;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use App\Presentation\Http\GraphQL\ProposalShapes;
use App\Presentation\Http\GraphQL\UserErrors;
use RuntimeException;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** `Mutation.answerBrainProposal(input)`: AnswerProposal, by the caller; the proposal as the answer left it. */
final readonly class AnswerBrainProposalMutation
{
    public function __construct(private Pipelines $pipelines, private Caller $caller)
    {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function __invoke(array $args, Client $client): array
    {
        $input = Arguments::input($args);
        $choice = $input['choice'] ?? null;
        $answered = $this->pipelines->run(AnswerProposal::class, new ProposalAnswer(
            $this->caller->by($client, null, null),
            Arguments::string($input, 'proposalId') ?? '',
            is_int($choice) ? $choice : -1,
            Arguments::enum($input, 'remember'),
            Arguments::string($input, 'subject'),
        ));

        return match (true) {
            $answered instanceof Answered => [
                'proposal' => ProposalShapes::of($answered->candidate),
                'rule' => $answered->rule === null ? null : self::rule($answered),
                'settled' => $answered->settled,
                'userErrors' => [],
            ],
            $answered instanceof InvalidValue,
            $answered instanceof NotFound,
            $answered instanceof NotHeld,
            $answered instanceof NoSuchChoice,
            $answered instanceof CantRemember => [
                'proposal' => null,
                'rule' => null,
                'settled' => 0,
                'userErrors' => UserErrors::of($answered),
            ],
            $answered instanceof BrokenPipe => throw new RuntimeException(
                'The proposal could not be answered',
                0,
                $answered->exception,
            ),
        };
    }

    /**
     * The remembered rule as `BrainFilterRule`: it is shaped where the filter rules are (the rule
     * API); until their store is wired in, nothing remembers a rule.
     *
     * @return array<string, mixed>
     */
    private static function rule(Answered $answered): array
    {
        throw new RuntimeException("The filter rule {$answered->rule?->id->asString()} has no GraphQL shape yet");
    }
}
