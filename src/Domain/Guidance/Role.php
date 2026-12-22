<?php

declare(strict_types=1);

namespace App\Domain\Guidance;

/** How a memory guides the agents: read at the start of every conversation, or read when its work comes up. */
enum Role: string
{
    case Rule = 'rule';
    case Skill = 'skill';

    /** How long the text of one may be, in characters. */
    public function longestText(): int
    {
        return $this === self::Rule ? GuidanceText::LONGEST_RULE : GuidanceText::LONGEST_SKILL;
    }
}
