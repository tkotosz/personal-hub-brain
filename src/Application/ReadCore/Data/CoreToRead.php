<?php

declare(strict_types=1);

namespace App\Application\ReadCore\Data;

use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;

/** The core as it is now: the reader's own, or that of the agent with this mind (the owner's: of all minds). */
final readonly class CoreToRead
{
    public function __construct(public Maker $reader, public ?Mind $of = null)
    {
    }
}
