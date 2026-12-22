<?php

declare(strict_types=1);

namespace App\Application\ApproveGuidance\Component;

use App\Application\ApproveGuidance\Data\GuidanceToApprove;
use App\Application\ApproveGuidance\Error\TextChanged;
use App\Application\ApproveGuidance\Error\TooManyRules;
use App\Application\Shared\Data\ListedGuidance;
use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Application\Shared\Error\OnlyTheOwner;
use App\Application\Shared\Error\SkillNameTaken;
use App\Application\Shared\GuidanceTexts;
use App\Application\Shared\Memories;
use App\Domain\Guidance\GuidanceBook;
use App\Domain\Guidance\GuidanceText;
use App\Domain\Guidance\Role;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Memory;
use App\Domain\Memory\MemoryRef;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The text the owner read put in force, in place of the one before; every rule for its role checked again. */
final readonly class Approve
{
    /** How long the rules in force may be together, in characters. */
    public const int LONGEST_RULES_TOGETHER = 20_000;

    public function __construct(
        private Memories $memories,
        private GuidanceBook $book,
        private GuidanceTexts $texts,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(
        GuidanceToApprove $approve,
    ): ListedGuidance|OnlyTheOwner|InvalidValue|NotFound|MemoryIsDeleted|TextChanged|SkillNameTaken|TooManyRules {
        if ($approve->by->maker !== Maker::Owner) {
            return new OnlyTheOwner();
        }
        $memory = $this->memories->live($approve->by, $approve->memory);
        if (!$memory instanceof Memory) {
            return $memory;
        }
        $guidance = $this->book->of($memory->ref);
        if ($guidance === null) {
            return new NotFound('guidance', $approve->memory);
        }
        $text = $this->texts->of($memory);
        if ($text->digest() !== $approve->digest) {
            return new TextChanged($memory->ref);
        }
        $refused = $text->problemAs($guidance->role) ?? match ($guidance->role) {
            Role::Skill => $this->nameTaken($text, $memory->ref),
            Role::Rule => $this->tooMuch($text, $memory->ref),
        };
        if ($refused !== null) {
            return $refused;
        }
        $approved = $guidance->withApproved($text, $this->clock->now());
        $this->book->keep($approved);

        return new ListedGuidance($approved, $text);
    }

    /** @throws RuntimeException the store is down */
    private function nameTaken(GuidanceText $text, MemoryRef $memory): ?SkillNameTaken
    {
        $taken = $this->texts->otherSkillCalled($text->name, $memory);

        return $taken === null ? null : new SkillNameTaken($text->name, $taken->memory);
    }

    /** @throws RuntimeException the store is down */
    private function tooMuch(GuidanceText $text, MemoryRef $memory): ?TooManyRules
    {
        $length = $text->length();
        foreach ($this->texts->all() as $other) {
            if ($other->guidance->role === Role::Rule && !$other->guidance->memory->equals($memory)) {
                $length += $other->guidance->approved?->length() ?? 0;
            }
        }

        return $length > self::LONGEST_RULES_TOGETHER ? new TooManyRules($length, self::LONGEST_RULES_TOGETHER) : null;
    }
}
