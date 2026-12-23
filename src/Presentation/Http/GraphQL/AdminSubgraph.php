<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Presentation\Http\GraphQL\Fields\AddBrainAliasMutation;
use App\Presentation\Http\GraphQL\Fields\AddBrainFilterRuleMutation;
use App\Presentation\Http\GraphQL\Fields\AddBrainNoteMutation;
use App\Presentation\Http\GraphQL\Fields\AddBrainReferenceMutation;
use App\Presentation\Http\GraphQL\Fields\AnswerBrainProposalMutation;
use App\Presentation\Http\GraphQL\Fields\ApproveBrainGuidanceMutation;
use App\Presentation\Http\GraphQL\Fields\AttachBrainFileMutation;
use App\Presentation\Http\GraphQL\Fields\BrainActionsQuery;
use App\Presentation\Http\GraphQL\Fields\BrainCoreQuery;
use App\Presentation\Http\GraphQL\Fields\BrainDryRunProposalQuery;
use App\Presentation\Http\GraphQL\Fields\BrainFilterRulesQuery;
use App\Presentation\Http\GraphQL\Fields\BrainGuidanceQuery;
use App\Presentation\Http\GraphQL\Fields\BrainMemoriesQuery;
use App\Presentation\Http\GraphQL\Fields\BrainMemoryAtQuery;
use App\Presentation\Http\GraphQL\Fields\BrainMemoryQuery;
use App\Presentation\Http\GraphQL\Fields\BrainProposalQuery;
use App\Presentation\Http\GraphQL\Fields\BrainReviewPileQuery;
use App\Presentation\Http\GraphQL\Fields\BrainSearchQuery;
use App\Presentation\Http\GraphQL\Fields\ChangeBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\ChangeBrainNoteMutation;
use App\Presentation\Http\GraphQL\Fields\CountBrainMemoryOpeningMutation;
use App\Presentation\Http\GraphQL\Fields\CreateBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\DeleteBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\LinkBrainMemoriesMutation;
use App\Presentation\Http\GraphQL\Fields\MarkBrainReferenceMutation;
use App\Presentation\Http\GraphQL\Fields\MergeBrainMemoriesMutation;
use App\Presentation\Http\GraphQL\Fields\ProposeBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\RemoveBrainAliasMutation;
use App\Presentation\Http\GraphQL\Fields\RemoveBrainFilterRuleMutation;
use App\Presentation\Http\GraphQL\Fields\RemoveBrainGuidanceMutation;
use App\Presentation\Http\GraphQL\Fields\RemoveBrainNoteMutation;
use App\Presentation\Http\GraphQL\Fields\RemoveBrainReferenceMutation;
use App\Presentation\Http\GraphQL\Fields\RestoreBrainMemoryMutation;
use App\Presentation\Http\GraphQL\Fields\SaveBrainGuidanceMutation;
use App\Presentation\Http\GraphQL\Fields\UndoBrainActionMutation;
use App\Presentation\Http\GraphQL\Fields\UnlinkBrainMemoriesMutation;
use App\Presentation\Http\GraphQL\Fields\UnmergeBrainMemoriesMutation;
use App\Presentation\Http\GraphQL\Fields\VoteOnBrainMemoriesMutation;
use Tkotosz\GraphQLFederation\Subgraph;

use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by its own class in `Fields/`, which runs a use case. Expected problems come
 * back as `userErrors`; a store that is down (a `BrokenPipe`) is a GraphQL error, as the
 * conventions say. A field's class is listed here by hand, in the schema's order.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(
        private readonly BrainSearchQuery $brainSearch,
        private readonly BrainMemoryQuery $brainMemory,
        private readonly BrainMemoryAtQuery $brainMemoryAt,
        private readonly BrainMemoriesQuery $brainMemories,
        private readonly BrainActionsQuery $brainActions,
        private readonly BrainProposalQuery $brainProposal,
        private readonly BrainReviewPileQuery $brainReviewPile,
        private readonly BrainDryRunProposalQuery $brainDryRunProposal,
        private readonly CreateBrainMemoryMutation $createBrainMemory,
        private readonly ChangeBrainMemoryMutation $changeBrainMemory,
        private readonly DeleteBrainMemoryMutation $deleteBrainMemory,
        private readonly RestoreBrainMemoryMutation $restoreBrainMemory,
        private readonly UndoBrainActionMutation $undoBrainAction,
        private readonly AddBrainNoteMutation $addBrainNote,
        private readonly ChangeBrainNoteMutation $changeBrainNote,
        private readonly RemoveBrainNoteMutation $removeBrainNote,
        private readonly AddBrainAliasMutation $addBrainAlias,
        private readonly RemoveBrainAliasMutation $removeBrainAlias,
        private readonly LinkBrainMemoriesMutation $linkBrainMemories,
        private readonly UnlinkBrainMemoriesMutation $unlinkBrainMemories,
        private readonly AddBrainReferenceMutation $addBrainReference,
        private readonly RemoveBrainReferenceMutation $removeBrainReference,
        private readonly MarkBrainReferenceMutation $markBrainReference,
        private readonly AttachBrainFileMutation $attachBrainFile,
        private readonly MergeBrainMemoriesMutation $mergeBrainMemories,
        private readonly UnmergeBrainMemoriesMutation $unmergeBrainMemories,
        private readonly ProposeBrainMemoryMutation $proposeBrainMemory,
        private readonly BrainFilterRulesQuery $brainFilterRules,
        private readonly AddBrainFilterRuleMutation $addBrainFilterRule,
        private readonly RemoveBrainFilterRuleMutation $removeBrainFilterRule,
        private readonly AnswerBrainProposalMutation $answerBrainProposal,
        private readonly BrainGuidanceQuery $brainGuidance,
        private readonly SaveBrainGuidanceMutation $saveBrainGuidance,
        private readonly ApproveBrainGuidanceMutation $approveBrainGuidance,
        private readonly RemoveBrainGuidanceMutation $removeBrainGuidance,
        private readonly BrainCoreQuery $brainCore,
        private readonly VoteOnBrainMemoriesMutation $voteOnBrainMemories,
        private readonly CountBrainMemoryOpeningMutation $countBrainMemoryOpening,
    ) {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.brainSearch' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->brainSearch)($args, self::client($context)),
                'Query.brainMemory' => fn (mixed $root, array $args, mixed $context): ?array
                    => ($this->brainMemory)($args, self::client($context)),
                'Query.brainMemoryAt' => fn (mixed $root, array $args, mixed $context): ?array
                    => ($this->brainMemoryAt)($args, self::client($context)),
                'Query.brainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->brainMemories)($args, self::client($context)),
                'Query.brainActions' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->brainActions)($args, self::client($context)),
                'Query.brainProposal' => fn (mixed $root, array $args): ?array => ($this->brainProposal)($args),
                'Query.brainReviewPile' => fn (mixed $root, array $args): array => ($this->brainReviewPile)($args),
                'Query.brainDryRunProposal' => fn (mixed $root, array $args): array
                    => ($this->brainDryRunProposal)($args),
                'Mutation.createBrainMemory' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->createBrainMemory)($args, self::client($context)),
                'Mutation.changeBrainMemory' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->changeBrainMemory)($args, self::client($context)),
                'Mutation.deleteBrainMemory' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->deleteBrainMemory)($args, self::client($context)),
                'Mutation.restoreBrainMemory' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->restoreBrainMemory)($args, self::client($context)),
                'Mutation.undoBrainAction' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->undoBrainAction)($args, self::client($context)),
                'Mutation.addBrainNote' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->addBrainNote)($args, self::client($context)),
                'Mutation.changeBrainNote' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->changeBrainNote)($args, self::client($context)),
                'Mutation.removeBrainNote' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->removeBrainNote)($args, self::client($context)),
                'Mutation.addBrainAlias' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->addBrainAlias)($args, self::client($context)),
                'Mutation.removeBrainAlias' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->removeBrainAlias)($args, self::client($context)),
                'Mutation.linkBrainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->linkBrainMemories)($args, self::client($context)),
                'Mutation.unlinkBrainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->unlinkBrainMemories)($args, self::client($context)),
                'Mutation.addBrainReference' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->addBrainReference)($args, self::client($context)),
                'Mutation.removeBrainReference' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->removeBrainReference)($args, self::client($context)),
                'Mutation.markBrainReference' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->markBrainReference)($args, self::client($context)),
                'Mutation.attachBrainFile' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->attachBrainFile)($args, self::client($context)),
                'Mutation.mergeBrainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->mergeBrainMemories)($args, self::client($context)),
                'Mutation.unmergeBrainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->unmergeBrainMemories)($args, self::client($context)),
                'Mutation.proposeBrainMemory' => fn (mixed $root, array $args): array
                    => ($this->proposeBrainMemory)($args),
                'Query.brainFilterRules' => fn (mixed $root, array $args): array => ($this->brainFilterRules)($args),
                'Mutation.addBrainFilterRule' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->addBrainFilterRule)($args, self::client($context)),
                'Mutation.removeBrainFilterRule' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->removeBrainFilterRule)($args, self::client($context)),
                'Mutation.answerBrainProposal' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->answerBrainProposal)($args, self::client($context)),
                'Query.brainGuidance' => fn (mixed $root, array $args): array => ($this->brainGuidance)($args),
                'Mutation.saveBrainGuidance' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->saveBrainGuidance)($args, self::client($context)),
                'Mutation.approveBrainGuidance' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->approveBrainGuidance)($args, self::client($context)),
                'Mutation.removeBrainGuidance' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->removeBrainGuidance)($args, self::client($context)),
                'Query.brainCore' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->brainCore)($args, self::client($context)),
                'Mutation.voteOnBrainMemories' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->voteOnBrainMemories)($args, self::client($context)),
                'Mutation.countBrainMemoryOpening' => fn (mixed $root, array $args, mixed $context): array
                    => ($this->countBrainMemoryOpening)($args, self::client($context)),
            ],
        );
    }

    /** The client the request comes from, which `ExecuteAdmin` gives as GraphQL's context. */
    private static function client(mixed $context): Client
    {
        return $context instanceof Client ? $context : Client::named(null);
    }
}
