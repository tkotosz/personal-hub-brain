<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Application\Shared\Data\ListedGuidance;
use App\Domain\Guidance\Guidance;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Guidance\GuidanceText;
use App\Domain\Guidance\Role;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use App\Domain\Memory\MemoryStore;
use RuntimeException;

/** What the memories that guide the agents say now, read from the memories and their notes. */
final readonly class GuidanceTexts
{
    public function __construct(private MemoryStore $store, private GuidanceBook $book)
    {
    }

    /** @throws RuntimeException the store is down */
    public function of(Memory $memory): GuidanceText
    {
        return GuidanceText::ofMemory($memory, $this->store->notesOf($memory->ref));
    }

    /**
     * Every one whose memory is not deleted, the first asked for first.
     *
     * @return list<ListedGuidance>
     * @throws RuntimeException the store is down
     */
    public function all(): array
    {
        $listed = [];
        foreach ($this->book->all() as $guidance) {
            $memory = $this->store->memory($guidance->memory);
            if ($memory !== null && !$memory->isDeleted()) {
                $listed[] = new ListedGuidance($guidance, $this->of($memory));
            }
        }

        return $listed;
    }

    /**
     * The other skill called this, now or as approved, any case: a skill is read by its name.
     *
     * @throws RuntimeException the store is down
     */
    public function otherSkillCalled(string $name, MemoryRef $than): ?Guidance
    {
        foreach ($this->all() as $listed) {
            if (
                $listed->guidance->role === Role::Skill
                && !$listed->guidance->memory->equals($than)
                && self::isCalled($listed, $name)
            ) {
                return $listed->guidance;
            }
        }

        return null;
    }

    /** Whether it has this name, now or as approved, any case. */
    public static function isCalled(ListedGuidance $listed, string $name): bool
    {
        $name = mb_strtolower(trim($name));

        return mb_strtolower($listed->current->name) === $name
            || mb_strtolower($listed->guidance->approved->name ?? '') === $name;
    }
}
