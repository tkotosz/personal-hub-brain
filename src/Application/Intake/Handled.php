<?php

declare(strict_types=1);

namespace App\Application\Intake;

use App\Domain\Memory\Id;

/** What a handler did: the action it recorded (none when nothing needed writing) and the memory it kept, updated or marked. */
final readonly class Handled
{
    public function __construct(public ?Id $action, public ?Id $memory)
    {
    }
}
