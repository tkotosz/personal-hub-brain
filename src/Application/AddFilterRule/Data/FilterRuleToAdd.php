<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Data;

use App\Application\Shared\Data\By;

/**
 * A filter rule to add: for the proposals of a service and kind, by sender (an address, or a host)
 * and a part of the subject for mail, to keep or forget them, and the reason shown with each decision.
 */
final readonly class FilterRuleToAdd
{
    public function __construct(
        public By $by,
        public string $service,
        public string $kind,
        public ?string $sender,
        public ?string $subject,
        public bool $keep,
        public string $reason,
    ) {
    }
}
