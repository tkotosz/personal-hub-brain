<?php

declare(strict_types=1);

namespace App\Application\AddFilterRule\Component;

use App\Application\AddFilterRule\Data\FilterRuleToAdd;
use App\Application\AddFilterRule\Data\RuleToRecord;
use App\Application\Shared\Error\RuleExists;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\FilterRules;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\MemoryStore;
use App\Domain\Memory\Moment;
use Psr\Clock\ClockInterface;
use RuntimeException;

/** The rule made from the request, every field checked, refused when an equal rule is kept. */
final readonly class MakeRule
{
    public function __construct(
        private MemoryStore $store,
        private FilterRules $rules,
        private ClockInterface $clock,
    ) {
    }

    /** @throws RuntimeException a store is down */
    public function __invoke(FilterRuleToAdd $add): RuleToRecord|InvalidValue|RuleExists
    {
        $rule = FilterRule::fromRow([
            'mind' => 'owner',
            'id' => $this->store->nextId()->asString(),
            'service' => $add->service,
            'kind' => $add->kind,
            'sender' => $add->sender,
            'subject' => $add->subject,
            'keep' => $add->keep,
            'reason' => $add->reason,
            'made_by' => $add->by->maker->value,
            'made_at' => Moment::write($this->clock->now()),
        ]);
        if ($rule instanceof InvalidValue) {
            return $rule;
        }
        foreach ($this->rules->all() as $existing) {
            if ($existing->isSameAs($rule)) {
                return new RuleExists($existing);
            }
        }

        return new RuleToRecord($add->by, $rule);
    }
}
