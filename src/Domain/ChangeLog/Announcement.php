<?php

declare(strict_types=1);

namespace App\Domain\ChangeLog;

/** One event the brain announces: its type, what it is about, and its data. */
final readonly class Announcement
{
    /** @param array<string, mixed> $data */
    public function __construct(public string $type, public string $subject, public array $data)
    {
    }
}
