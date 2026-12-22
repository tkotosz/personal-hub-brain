<?php

declare(strict_types=1);

use App\Tests\Application\AddAliasContext;
use App\Tests\Application\AddFilterRuleContext;
use App\Tests\Application\AddNoteContext;
use App\Tests\Application\AddReferenceContext;
use App\Tests\Application\AgentsMindsContext;
use App\Tests\Application\AnnouncementsContext;
use App\Tests\Application\AnswerProposalContext;
use App\Tests\Application\ApproveGuidanceContext;
use App\Tests\Application\AttachFileContext;
use App\Tests\Application\ChangeLogContext;
use App\Tests\Application\ChangeMemoryContext;
use App\Tests\Application\ChangeNoteContext;
use App\Tests\Application\CountOpeningContext;
use App\Tests\Application\CreateMemoryContext;
use App\Tests\Application\DeleteMemoryContext;
use App\Tests\Application\DryRunProposalContext;
use App\Tests\Application\EmbedAllAgainContext;
use App\Tests\Application\EmbedMemoriesContext;
use App\Tests\Application\EmbedTextContext;
use App\Tests\Application\FilterRulesContext;
use App\Tests\Application\FindByAddressContext;
use App\Tests\Application\GetMemoryContext;
use App\Tests\Application\GuidanceContext;
use App\Tests\Application\ImportFilterRulesContext;
use App\Tests\Application\ImportMemoriesContext;
use App\Tests\Application\IntakeContext;
use App\Tests\Application\LinkMemoriesContext;
use App\Tests\Application\ListFilterRulesContext;
use App\Tests\Application\ListGuidanceContext;
use App\Tests\Application\ListMemoriesContext;
use App\Tests\Application\MarkReferenceContext;
use App\Tests\Application\MeaningContext;
use App\Tests\Application\MemoriesContext;
use App\Tests\Application\MergeMemoriesContext;
use App\Tests\Application\ProcessCandidatesContext;
use App\Tests\Application\ProcessProposalContext;
use App\Tests\Application\ProposalStateContext;
use App\Tests\Application\ProposeFromFileContext;
use App\Tests\Application\ProposeMemoryContext;
use App\Tests\Application\ReadCoreContext;
use App\Tests\Application\RecentActionsContext;
use App\Tests\Application\RefusalsContext;
use App\Tests\Application\RemoveAliasContext;
use App\Tests\Application\RemoveFilterRuleContext;
use App\Tests\Application\RemoveGuidanceContext;
use App\Tests\Application\RemoveNoteContext;
use App\Tests\Application\RemoveReferenceContext;
use App\Tests\Application\ResendSearchDocumentsContext;
use App\Tests\Application\RestoreMemoryContext;
use App\Tests\Application\ReviewPileContext;
use App\Tests\Application\SaveGuidanceContext;
use App\Tests\Application\SearchMemoriesContext;
use App\Tests\Application\UndoActionContext;
use App\Tests\Application\UnlinkMemoriesContext;
use App\Tests\Application\UnmergeMemoriesContext;
use App\Tests\Application\VoteOnMemoriesContext;
use App\Tests\Application\VotesContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            // shared: memories a scenario starts with, the change log, refusals, what the intake features share
            MemoriesContext::class,
            ChangeLogContext::class,
            RefusalsContext::class,
            IntakeContext::class,
            MeaningContext::class,
            GuidanceContext::class,
            VotesContext::class,
            // what several agents see and change
            AgentsMindsContext::class,
            // one per use case
            CreateMemoryContext::class,
            FindByAddressContext::class,
            GetMemoryContext::class,
            SearchMemoriesContext::class,
            ListMemoriesContext::class,
            RecentActionsContext::class,
            UndoActionContext::class,
            AddNoteContext::class,
            ChangeNoteContext::class,
            RemoveNoteContext::class,
            AddAliasContext::class,
            RemoveAliasContext::class,
            LinkMemoriesContext::class,
            UnlinkMemoriesContext::class,
            ChangeMemoryContext::class,
            DeleteMemoryContext::class,
            RestoreMemoryContext::class,
            AddReferenceContext::class,
            RemoveReferenceContext::class,
            MarkReferenceContext::class,
            AttachFileContext::class,
            MergeMemoriesContext::class,
            UnmergeMemoriesContext::class,
            AnnouncementsContext::class,
            ResendSearchDocumentsContext::class,
            ImportMemoriesContext::class,
            ProposeMemoryContext::class,
            ProcessCandidatesContext::class,
            ProcessProposalContext::class,
            FilterRulesContext::class,
            AddFilterRuleContext::class,
            ListFilterRulesContext::class,
            RemoveFilterRuleContext::class,
            ImportFilterRulesContext::class,
            ProposalStateContext::class,
            ReviewPileContext::class,
            AnswerProposalContext::class,
            DryRunProposalContext::class,
            ProposeFromFileContext::class,
            EmbedTextContext::class,
            EmbedMemoriesContext::class,
            EmbedAllAgainContext::class,
            SaveGuidanceContext::class,
            ApproveGuidanceContext::class,
            RemoveGuidanceContext::class,
            ListGuidanceContext::class,
            VoteOnMemoriesContext::class,
            CountOpeningContext::class,
            ReadCoreContext::class,
        ),
    ),
);
