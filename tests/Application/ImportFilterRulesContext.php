<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\ImportFilterRules\Data\RulesToImport;
use App\Application\ImportFilterRules\Error\RulesRefused;
use App\Application\ImportFilterRules\ImportFilterRules;
use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of ImportFilterRules (features/import_filter_rules.feature): the standalone brain's rules as a table. */
final class ImportFilterRulesContext implements Context
{
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly Run $run,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given("the standalone brain's mail rules:")]
    public function theStandaloneRules(TableNode $table): void
    {
        foreach ($table->getHash() as $row) {
            $this->rows[] = [
                'id' => $row['id'],
                'action' => $row['action'],
                'sender' => $row['sender'],
                'subject' => $row['subject'] === '' ? null : $row['subject'],
                'made_by' => $row['made_by'],
                'made_at' => $row['made_at'],
            ];
        }
    }

    #[When('the system imports the rules')]
    public function theSystemImports(): void
    {
        $this->import(false);
    }

    #[When('the system checks the rules in a dry run')]
    public function theSystemChecks(): void
    {
        $this->import(true);
    }

    #[Then('it imported :count filter rules')]
    public function itImported(int $count): void
    {
        $imported = $this->lastResult->value;
        Assert::isInstanceOf($imported, FilterRulesImported::class, print_r($imported, true));
        Assert::same($imported->rules, $count);
    }

    #[Then('/^it is refused, saying: (.+)$/')]
    public function itIsRefusedSaying(string $problem): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, RulesRefused::class, print_r($refusal, true));
        Assert::true(in_array($problem, $refusal->problems, true), implode('; ', $refusal->problems));
    }

    private function import(bool $dryRun): void
    {
        ($this->run)(fn (): mixed => $this->pipelines->run(
            ImportFilterRules::class,
            new RulesToImport(new By(Maker::System), $this->rows, $dryRun),
        ));
    }
}
