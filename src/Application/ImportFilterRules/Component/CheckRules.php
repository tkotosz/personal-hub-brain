<?php

declare(strict_types=1);

namespace App\Application\ImportFilterRules\Component;

use App\Application\ImportFilterRules\Data\RulesChecked;
use App\Application\ImportFilterRules\Data\RulesToImport;
use App\Application\ImportFilterRules\Error\RulesRefused;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use RuntimeException;

/**
 * Every row read as a mail rule (service mail, kind mail, its id, maker and time kept, with the
 * reason "the mail rule: keep mail from <sender>"), and checked against the rules kept and against
 * each other: all problems are collected, none of the rules is taken when there is one.
 */
final readonly class CheckRules
{
    public function __construct(private FilterRules $kept)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(RulesToImport $import): RulesChecked|RulesRefused
    {
        $kept = $this->kept->all();
        $rules = [];
        $problems = [];
        foreach ($import->rows as $n => $row) {
            $rule = self::read($row);
            if ($rule instanceof InvalidValue) {
                $problems[] = "rules[{$n}].{$rule->field} {$rule->problem}";
                continue;
            }
            $problem = self::clash($rule, $kept, $rules);
            if ($problem !== null) {
                $problems[] = "rules[{$n}] {$problem}";
                continue;
            }
            $rules[] = $rule;
        }

        return $problems === [] ? new RulesChecked($import->by, $rules, $import->dryRun) : new RulesRefused($problems);
    }

    /** @param array<string, mixed> $row */
    private static function read(array $row): FilterRule|InvalidValue
    {
        $action = $row['action'] ?? null;
        if ($action !== 'keep' && $action !== 'forget') {
            return new InvalidValue('action', 'is not keep or forget');
        }
        $sender = $row['sender'] ?? null;
        $subject = $row['subject'] ?? null;
        if (!is_string($sender) || ($subject !== null && !is_string($subject))) {
            return new InvalidValue('sender', 'and subject must be text (the subject may be null)');
        }

        return FilterRule::fromRow([
            'mind' => 'owner',
            'id' => $row['id'] ?? null,
            'service' => 'mail',
            'kind' => Kind::Mail->value,
            'sender' => $sender,
            'subject' => $subject,
            'keep' => $action === 'keep',
            'reason' => "the mail rule: {$action} mail from " . trim($sender)
                . ($subject === null ? '' : ' with "' . trim($subject) . '" in the subject'),
            'made_by' => $row['made_by'] ?? null,
            'made_at' => $row['made_at'] ?? null,
        ]);
    }

    /**
     * What is wrong with the rule beside the rules kept and the rules read before it, if anything.
     *
     * @param list<FilterRule> $kept
     * @param list<FilterRule> $before
     */
    private static function clash(FilterRule $rule, array $kept, array $before): ?string
    {
        foreach ($kept as $existing) {
            if ($existing->id->equals($rule->id) || $existing->isSameAs($rule)) {
                return "is a rule kept already: {$existing->describe()}";
            }
        }
        foreach ($before as $other) {
            if ($other->id->equals($rule->id) || $other->isSameAs($rule)) {
                return "is the same rule as another in the file: {$other->describe()}";
            }
        }

        return null;
    }
}
