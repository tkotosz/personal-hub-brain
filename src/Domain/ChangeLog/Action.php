<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

use App\Domain\Memory\Id;
use App\Domain\Memory\Maker;
use DateTimeImmutable;

/**
 * One action: everything a use case changed at once, by whom, why, in which context ("the
 * phone", "Claude Code on the server"), and when. An undo is an action that names the action it
 * takes back.
 */
final readonly class Action
{
    public function __construct(
        public Id $id,
        public Maker $actor,
        public string $reason,
        public ?string $context,
        public DateTimeImmutable $at,
        public ?Id $undoes,
    ) {
    }
}
