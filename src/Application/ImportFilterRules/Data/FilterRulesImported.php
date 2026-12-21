<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Data;

use App\Domain\Memory\Id;

/**
 * What an import did: how many rules, the action that recorded them (none for a dry run, which
 * records nothing), and how many held candidates they decided.
 */
final readonly class FilterRulesImported
{
    public function __construct(public int $rules, public ?Id $action, public int $settled)
    {
    }
}
