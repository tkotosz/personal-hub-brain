<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Id;

/**
 * What a change did: the memory, note, reference, alias or link (`owner/<id>`), the action
 * recorded, to undo it by (none when nothing needed to change), and the memory it is on (the
 * memory itself, for a change of a memory): what a mutation's payload reads, as a removed item is
 * gone.
 */
final readonly class Recorded
{
    public function __construct(public string $ref, public ?Id $action, public string $memory)
    {
    }
}
