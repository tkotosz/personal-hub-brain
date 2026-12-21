<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules;

use App\Application\ImportFilterRules\Component\CheckRules;
use App\Application\ImportFilterRules\Component\RecordRules;
use App\Application\ImportFilterRules\Component\SettleHeld;
use App\Application\ImportFilterRules\Data\FilterRulesImported;
use App\Application\ImportFilterRules\Data\RulesToImport;
use App\Application\ImportFilterRules\Error\RulesRefused;
use App\Domain\ChangeLog\ChangedMeanwhile;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The standalone brain's mail rules brought in as filter rules (ids, makers and times kept): every
 * row read and checked, none of them already there, then all recorded as one action; the held mail
 * they decide is carried out. A dry run stops before recording.
 */
final readonly class ImportFilterRules
{
    /** @return Pipeline<RulesToImport, FilterRulesImported, RulesRefused|ChangedMeanwhile|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(RulesToImport::class, 'Import filter rules')
            ->pipe(CheckRules::class)
            ->pipe(RecordRules::class)
            ->pipe(SettleHeld::class);
    }
}
