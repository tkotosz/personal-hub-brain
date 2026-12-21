<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/** One memory space: the owner's life, or Claude's know-how. Every memory belongs to one mind. */
enum Mind: string
{
    case Owner = 'owner';
    case Claude = 'claude';
}
