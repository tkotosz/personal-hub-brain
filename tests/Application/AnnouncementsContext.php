<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\Data\Recorded;
use App\Domain\ChangeLog\Announcement;
use App\Infrastructure\Memory\InMemoryMemoryStore;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

use function Safe\json_decode;
use function Safe\preg_match;
use function Safe\preg_replace_callback;

/**
 * What any scenario checks about what the brain announced (features/announcements.feature): the
 * announcements the last use case made, not those of the Givens (`Run` notes how many the store
 * had made before it ran). A table names a memory by its title, `{title}` in a value is that
 * memory's id, `{the action}` the id of the last action recorded, `\n` a line break. Order is not
 * checked: what is announced is.
 */
final class AnnouncementsContext implements Context
{
    public function __construct(
        private readonly InMemoryMemoryStore $store,
        private readonly LastResult $lastResult,
        private readonly Named $named,
        private readonly Kept $kept,
    ) {
    }

    #[Then('the brain announces:')]
    public function theBrainAnnounces(TableNode $table): void
    {
        $expected = array_map(
            fn (array $row): string => "{$row['type']} {$this->subject($row['about'])}",
            $table->getHash(),
        );
        $actual = array_map(static fn (Announcement $a): string => "{$a->type} {$a->subject}", $this->made());
        sort($expected);
        sort($actual);

        Assert::same($actual, $expected);
    }

    #[Then('the brain announces nothing')]
    public function theBrainAnnouncesNothing(): void
    {
        Assert::same($this->made(), []);
    }

    #[Then('the announcement :type about :title says:')]
    public function theAnnouncementSays(string $type, string $title, TableNode $table): void
    {
        $announcement = $this->announcement($type, $title);

        Assert::same(self::sorted($announcement->data), self::sorted($this->fields($table)));
    }

    #[Then('the search document of :title is:')]
    public function theSearchDocumentIs(string $title, TableNode $table): void
    {
        $announcement = $this->announcement('brain.searchDocument.updated', $title);

        Assert::same(self::sorted($announcement->data), self::sorted($this->fields($table)));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function sorted(array $data): array
    {
        ksort($data);

        return $data;
    }

    private function announcement(string $type, string $title): Announcement
    {
        $subject = $this->subject($title);
        $found = array_values(array_filter(
            $this->made(),
            static fn (Announcement $a): bool => $a->type === $type && $a->subject === $subject,
        ));
        $said = implode(', ', array_map(
            static fn (Announcement $a): string => "{$a->type} {$a->subject}",
            $this->made(),
        ));
        Assert::count($found, 1, "Expected one {$type} about \"{$title}\", the brain announced: {$said}");

        return $found[0];
    }

    /** @return list<Announcement> what the last use case announced */
    private function made(): array
    {
        return array_slice($this->store->announced(), $this->lastResult->announcedBefore);
    }

    /** The memory's id when the scenario names it (the one the last use case made too), otherwise the text as it is. */
    private function subject(string $about): string
    {
        if ($about === 'the action') {
            $log = $this->store->log();
            Assert::notEmpty($log, 'Nothing is recorded');

            return $log[array_key_last($log)]->action->id->asString();
        }
        if (!$this->named->has($about) && $this->lastResult->value instanceof Recorded) {
            $this->kept->memory($about);
        }

        return $this->named->has($about) ? $this->named->ref($about) : $about;
    }

    /**
     * A table of field and value as the data it describes: a value starting with `[` is JSON, a
     * number is a number, `{title}` is that memory's id.
     *
     * @return array<string, mixed>
     */
    private function fields(TableNode $table): array
    {
        $fields = [];
        foreach ($table->getHash() as $row) {
            $value = preg_replace_callback(
                '/\{([^}"]+)\}/',
                fn (array $match): string => $this->subject(is_string($match[1]) ? $match[1] : ''),
                $row['value'],
            );
            $fields[$row['field']] = match (true) {
                in_array($value[0] ?? '', ['[', '{'], true), $value === 'true' => json_decode($value, true),
                preg_match('/^\d+$/', $value) === 1 => (int) $value,
                default => str_replace('\n', "\n", $value),
            };
        }

        return $fields;
    }
}
