<?php

declare(strict_types=1);

namespace App\Application\FindByAddress;

use App\Application\FindByAddress\Component\MemoryAt;
use App\Application\FindByAddress\Data\WhichAddress;
use App\Application\GetMemory\Component\FindView;
use App\Application\GetMemory\ReadModel\MemoryView;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The memory a reference's address belongs to (a web page kept already), with everything it has. */
final readonly class FindByAddress
{
    /** @return Pipeline<WhichAddress, MemoryView, InvalidValue|NotFound|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(WhichAddress::class, 'Find a memory by address')
            ->pipe(MemoryAt::class)
            ->pipe(FindView::class);
    }
}
