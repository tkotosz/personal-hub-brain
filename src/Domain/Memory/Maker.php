<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * Whose hand made a memory, a link or a change: the owner's, Claude's, an automation's (a rule of
 * the automations service calling the brain) or the brain's own.
 */
enum Maker: string
{
    case Owner = 'owner';
    case Claude = 'claude';
    case Automations = 'automations';
    case System = 'system';
}
