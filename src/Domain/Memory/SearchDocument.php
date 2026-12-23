<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeZone;

/**
 * What the search service is told about an owner's memory (personal-hub contract/search.md): its
 * title, its notes' text, its kind and aliases as keywords, when it happened, the hub record it is
 * about, and whether its words describe something, so search also finds it by meaning (an activity's
 * and a place's are a name and numbers). Nothing else: no evidence (raw mail text), no properties,
 * no other references. Cut to the contract's limits.
 */
final readonly class SearchDocument
{
    public const int LONGEST_TITLE = 300;
    public const int LONGEST_TEXT = 20000;
    public const int MOST_KEYWORDS = 50;
    public const int LONGEST_KEYWORD = 100;

    /** Attachments: a memory with a file is not about that file. */
    private const string FILES = 'files';

    /** @param array<string, mixed> $data */
    private function __construct(public string $id, public array $data)
    {
    }

    /**
     * @param list<Note> $notes oldest first
     * @param list<Alias> $aliases
     * @param list<Reference> $references
     */
    public static function of(Memory $memory, array $notes, array $aliases, array $references): self
    {
        $id = $memory->ref->asString();
        $texts = array_map(static fn (Note $note): string => $note->text, $notes);
        $text = mb_substr(implode("\n\n", $texts), 0, self::LONGEST_TEXT);
        $keywords = array_map(
            static fn (string $keyword): string => mb_substr($keyword, 0, self::LONGEST_KEYWORD),
            [$memory->kind->value, ...array_map(static fn (Alias $alias): string => $alias->name, $aliases)],
        );
        $about = self::about($references);
        $from = $memory->happenedAt?->from->setTimezone(new DateTimeZone('UTC'));

        return new self($id, [
            'type' => 'memory',
            'id' => $id,
            'title' => mb_substr($memory->title, 0, self::LONGEST_TITLE),
            ...($text === '' ? [] : ['text' => $text]),
            'link' => "/brain/memories/{$id}",
            ...($from === null ? [] : ['date' => $from->format('Y-m-d\TH:i:s.v\Z')]),
            'keywords' => array_slice($keywords, 0, self::MOST_KEYWORDS),
            ...(self::isDescribed($memory->kind) ? ['described' => true] : []),
            ...($about === null ? [] : ['about' => ['service' => $about->service, 'id' => $about->id]]),
        ]);
    }

    private static function isDescribed(Kind $kind): bool
    {
        return match ($kind) {
            Kind::Activity, Kind::Place => false,
            default => true,
        };
    }

    /**
     * The one hub record the memory is about: none when it has none, or several.
     *
     * @param list<Reference> $references
     */
    private static function about(array $references): ?HubRecord
    {
        $records = [];
        foreach ($references as $reference) {
            $record = $reference->goneAt === null ? HubRecord::at($reference->address) : null;
            if ($record !== null && $record->service !== self::FILES) {
                $records[] = $record;
            }
        }

        return count($records) === 1 ? $records[0] : null;
    }
}
