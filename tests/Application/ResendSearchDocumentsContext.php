<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ResendSearchDocuments\Data\ReindexRequested;
use App\Application\ResendSearchDocuments\Data\Resent;
use App\Application\ResendSearchDocuments\ResendSearchDocuments;
use App\Domain\ChangeLog\Announcement;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ResendSearchDocuments use case (features/resend_search_documents.feature). */
final class ResendSearchDocumentsContext implements Context
{
    private const string REINDEX = 'reindex-1';

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
        private readonly InMemoryMemoryStore $store,
    ) {
    }

    #[When('the search service asks the brain to send its documents again')]
    public function theBrainIsAsked(): void
    {
        $this->ask(['brain']);
    }

    #[When('the search service asks every service to send its documents again')]
    public function everyServiceIsAsked(): void
    {
        $this->ask(null);
    }

    #[When('the search service asks media and files to send their documents again')]
    public function otherServicesAreAsked(): void
    {
        $this->ask(['media', 'files']);
    }

    #[Then('the reindex is completed with :count documents')]
    public function theReindexIsCompleted(int $count): void
    {
        Assert::eq($this->lastResult->value, new Resent($count));
        $completed = array_values(array_filter(
            array_slice($this->store->announced(), $this->lastResult->announcedBefore),
            static fn (Announcement $a): bool => $a->type === 'brain.searchReindex.completed',
        ));
        Assert::count($completed, 1);
        Assert::same($completed[0]->data, ['reindexId' => self::REINDEX, 'count' => $count]);
    }

    /** @param list<string>|null $services */
    private function ask(?array $services): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ResendSearchDocuments::class,
            new ReindexRequested(self::REINDEX, $services),
        ));
    }
}
