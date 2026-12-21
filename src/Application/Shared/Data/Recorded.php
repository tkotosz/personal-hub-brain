<?php

declare(strict_types=1);

namespace App\Application\Shared\Data;

use App\Domain\Memory\Id;

/**
 * What a change did: the memory, note, reference, alias or link (`owner/<id>`), and the action
 * recorded, to undo it by; no action when nothing needed to change.
 */
final readonly class Recorded
{
    public function __construct(public string $ref, public ?Id $action)
    {
    }
}
