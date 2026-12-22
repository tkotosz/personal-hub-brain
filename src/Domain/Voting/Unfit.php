<?php

declare(strict_types=1);

namespace App\Domain\Voting;

/** Why a memory can't be in the core, whatever its votes. */
enum Unfit: string
{
    /** a rule or a skill, waiting or in force: what is loaded of those is what the owner approved */
    case Guides = 'guides';
    /** a mail, or made from one: what a stranger wrote must not reach every conversation */
    case FromMail = 'from_mail';
}
