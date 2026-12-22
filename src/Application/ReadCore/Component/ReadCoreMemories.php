<?php

declare(strict_types=1);

namespace App\Application\ReadCore\Component;

use App\Application\ReadCore\Data\CoreToRead;
use App\Application\Shared\CoreMemories;
use App\Application\Shared\Data\Core;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Maker;
use RuntimeException;

/** The core as the votes make it now. Reading it is no vote. */
final readonly class ReadCoreMemories
{
    public function __construct(private CoreMemories $core)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(CoreToRead $core): Core|InvalidValue
    {
        if ($core->of === null) {
            return $this->core->now($core->reader);
        }

        return $core->reader->reaches($core->of)
            ? $this->core->now(Maker::agentOf($core->of) ?? Maker::Owner)
            : new InvalidValue('mind', "is another agent's own");
    }
}
