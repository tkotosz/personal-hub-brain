<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Data\Core;
use App\Application\Shared\Data\CoreMemory;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Link;
use App\Domain\Memory\LinkType;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Reference;
use App\Domain\Voting\CoreText;
use App\Domain\Voting\Unfit;
use App\Domain\Voting\Vote;
use App\Domain\Voting\VoteBook;
use App\Domain\Voting\VotedMemory;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** Which memories the votes brought into the core, and which can't be in it whatever their votes. */
final readonly class CoreMemories
{
    /** Where the mail service's records are. */
    private const string MAIL_RECORDS = 'hub://mail/';

    public function __construct(
        private MemoryStore $store,
        private GuidanceBook $guidance,
        private VoteBook $votes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The core now. From the highest score down: a memory is in until the first that does not fit, so none
     * gets in ahead of one with a higher score.
     *
     * @throws RuntimeException the store is down
     */
    public function now(Maker $reader): Core
    {
        $now = $this->clock->now();
        $in = [];
        $next = [];
        $length = 0;
        foreach (VotedMemory::ranked($this->votes->since(Vote::countingSince($now)), $now) as $voted) {
            if ($voted->score <= 0 || count($next) === Core::MOST_NEXT) {
                break;
            }
            $memory = $reader->reaches($voted->memory->mind) ? $this->store->memory($voted->memory) : null;
            if ($memory === null || $memory->isDeleted() || $this->whyNot($memory) !== null) {
                continue;
            }
            $text = CoreText::of($memory, $this->store->notesOf($memory->ref));
            $fits = $next === []
                && $voted->score >= Core::LEAST_SCORE
                && $length + $text->length() <= Core::LONGEST;
            if ($fits) {
                $in[] = new CoreMemory($voted, $memory->kind, $text);
                $length += $text->length();
            } else {
                $next[] = new CoreMemory($voted, $memory->kind, $text);
            }
        }

        return new Core($in, $next, $length, $now);
    }

    /**
     * What keeps the memory out of the core, whatever its votes; null when nothing does.
     *
     * @throws RuntimeException the store is down
     */
    public function whyNot(Memory $memory): ?Unfit
    {
        return match (true) {
            $this->guidance->of($memory->ref) !== null => Unfit::Guides,
            $this->isFromMail($memory, []) => Unfit::FromMail,
            default => null,
        };
    }

    /**
     * A mail, a memory that has a mail record, or one that came from such a memory, however far back.
     *
     * @param list<string> $seen the memories looked at on the way here: two may name each other
     * @throws RuntimeException the store is down
     */
    private function isFromMail(Memory $memory, array $seen): bool
    {
        if (
            $memory->kind === Kind::Mail
            || array_any(
                $this->store->referencesOf($memory->ref),
                static fn (Reference $has): bool => str_starts_with($has->address, self::MAIL_RECORDS),
            )
        ) {
            return true;
        }
        $seen[] = $memory->ref->asString();

        return array_any(
            $this->sourcesOf($memory),
            fn (MemoryRef $source): bool => !in_array($source->asString(), $seen, true)
                && $this->isMemoryFromMail($source, $seen),
        );
    }

    /**
     * @param list<string> $seen
     * @throws RuntimeException the store is down
     */
    private function isMemoryFromMail(MemoryRef $ref, array $seen): bool
    {
        $memory = $this->store->memory($ref);

        return $memory !== null && $this->isFromMail($memory, $seen);
    }

    /**
     * The memories it came from: its origin, and those it is linked to as such.
     *
     * @return list<MemoryRef>
     * @throws RuntimeException the store is down
     */
    private function sourcesOf(Memory $memory): array
    {
        $linked = array_map(
            static fn (Link $link): MemoryRef => $link->to,
            $this->store->linksFrom($memory->ref, LinkType::CameFrom),
        );

        return $memory->origin->memory === null ? $linked : [$memory->origin->memory, ...$linked];
    }
}
