<?php

declare(strict_types=1);

namespace App\Application\ImportMemories\Data;

use App\Domain\Memory\Id;

/** What was imported (or, on a dry run, would be), and the action that recorded it (none on a dry run). */
final readonly class Imported
{
    public function __construct(
        public int $memories,
        public int $notes,
        public int $aliases,
        public int $references,
        public int $links,
        public ?Id $action,
    ) {
    }

    public static function of(ImportPlan $plan, ?Id $action): self
    {
        return new self(
            count($plan->memories),
            count($plan->notes),
            count($plan->aliases),
            count($plan->references),
            count($plan->links),
            $action,
        );
    }
}
