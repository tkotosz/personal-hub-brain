<?php

declare(strict_types=1);

namespace App\Domain\Intake;

/** What an answer remembers a mail by: the sender's whole address, or the sender's domain (its full host). */
enum RememberBy: string
{
    case Sender = 'sender';
    case Domain = 'domain';
}
