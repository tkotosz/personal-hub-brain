<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeZone;

/**
 * What the search service is told about an owner's memory (personal-hub contract/search.md): its
 * title, its notes' text, its kind and aliases as keywords, when it happened. Nothing else: no
 * evidence (raw mail text), no properties, no references. Cut to the contract's limits.
 */
final readonly class SearchDocument
{
    public const int LONGEST_TITLE = 300;
    public const int LONGEST_TEXT = 20000;
    public const int MOST_KEYWORDS = 50;
    public const int LONGEST_KEYWORD = 100;

    /** @param array<string, mixed> $data */
    private function __construct(public string $id, public array $data)
    {
    }

    /**
     * @param list<Note> $notes oldest first
     * @param list<Alias> $aliases
     */
    public static function of(Memory $memory, array $notes, array $aliases): self
    {
        $id = $memory->ref->asString();
        $texts = array_map(static fn (Note $note): string => $note->text, $notes);
        $text = mb_substr(implode("\n\n", $texts), 0, self::LONGEST_TEXT);
        $keywords = array_map(
            static fn (string $keyword): string => mb_substr($keyword, 0, self::LONGEST_KEYWORD),
            [$memory->kind->value, ...array_map(static fn (Alias $alias): string => $alias->name, $aliases)],
        );
        $from = $memory->happenedAt?->from->setTimezone(new DateTimeZone('UTC'));

        return new self($id, [
            'type' => 'memory',
            'id' => $id,
            'title' => mb_substr($memory->title, 0, self::LONGEST_TITLE),
            ...($text === '' ? [] : ['text' => $text]),
            'link' => "/brain/memories/{$id}",
            ...($from === null ? [] : ['date' => $from->format('Y-m-d\TH:i:s.v\Z')]),
            'keywords' => array_slice($keywords, 0, self::MOST_KEYWORDS),
        ]);
    }
}
