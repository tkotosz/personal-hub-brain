<?php

declare(strict_types=1);

namespace App\Application\AnswerProposal;

use App\Application\AddFilterRule\Component\MakeRule;
use App\Application\AddFilterRule\Component\RecordRule;
use App\Application\AddFilterRule\Component\SettleHeld;
use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\AddFilterRule\Data\RuleRecorded;
use App\Application\AddFilterRule\Data\RuleToRecord;
use App\Application\Shared\Data\By;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\RememberBy;

/**
 * Remembers an answer as a filter rule of the mail's service and kind, by the caller, as
 * AddFilterRule adds one: the sender's address, or its domain (`@` and the full host), maybe
 * narrowed by a part of the subject. The answer itself is carried out already, so a rule that
 * can't be added (one like it exists) leaves it as it is: no rule, nothing settled.
 */
final readonly class RememberAsFilterRule implements RememberAnswer
{
    public function __construct(private MakeRule $make, private RecordRule $record, private SettleHeld $settle)
    {
    }

    public function remember(
        Candidate $candidate,
        bool $keep,
        RememberBy $by,
        ?string $subject,
        By $caller,
    ): Remembered {
        $sender = $candidate->message->sender() ?? '';
        $at = strrpos($sender, '@');
        $pattern = $by === RememberBy::Domain && $at !== false ? substr($sender, $at) : $sender;
        $reason = 'remembered from an answer: ' . ($keep ? 'keep' : 'forget') . " mail from {$pattern}"
            . ($subject === null ? '' : " with \"{$subject}\" in the subject");
        if (mb_strlen($reason) > FilterRule::LONGEST) {
            $reason = rtrim(mb_substr($reason, 0, FilterRule::LONGEST - 1)) . '…';
        }
        $made = ($this->make)(new FilterRuleToAdd(
            $caller,
            $candidate->service,
            $candidate->message->kind->value,
            $pattern,
            $subject,
            $keep,
            $reason,
        ));
        if (!$made instanceof RuleToRecord) {
            return new Remembered(null, 0);
        }
        $recorded = ($this->record)($made);
        if (!$recorded instanceof RuleRecorded) {
            return new Remembered(null, 0);
        }
        $changed = ($this->settle)($recorded);

        return new Remembered($changed->rule, $changed->settled);
    }
}
