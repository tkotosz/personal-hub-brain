<?php

declare(strict_types=1);

namespace App\Application\FindByAddress\Data;

use App\Domain\Memory\Maker;

/** The address to look for, as a reference holds it (`https://example.com/article`, `hub://files/<id>`). */
final readonly class WhichAddress
{
    public function __construct(public Maker $reader, public string $address)
    {
    }
}
