<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Data;

use App\Application\Shared\Data\ListedGuidance;
use App\Domain\Memory\Id;

/** What was saved, and the action that changed the memory (none when it said the same already). */
final readonly class GuidanceSaved
{
    public function __construct(public ListedGuidance $saved, public ?Id $action)
    {
    }
}
