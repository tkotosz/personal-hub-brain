<?php

declare(strict_types=1);

namespace App\Application\SaveGuidance\Data;

use App\Application\Shared\Data\By;
use App\Domain\Guidance\Role;

/**
 * A core memory or a skill to save: a new memory (no `memory`: then its name is needed), or one there
 * is (`claude/<id>`), whose fields left out (null) stay as they are. `text` is its one note.
 */
final readonly class GuidanceToSave
{
    public function __construct(
        public By $by,
        public Role $role,
        public ?string $memory,
        public ?string $name,
        public ?string $appliesWhen,
        public ?string $why,
        public ?string $text,
        public ?string $origin,
    ) {
    }
}
