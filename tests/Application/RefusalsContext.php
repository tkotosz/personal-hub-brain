<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Shared\Error\MemoryIsDeleted;
use App\Application\Shared\Error\NotFound;
use App\Domain\Memory\InvalidValue;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Webmozart\Assert\Assert;

/** The refusals every use case can give: a value that can't be, something not found, a deleted memory. */
final class RefusalsContext implements Context
{
    public function __construct(private readonly LastResult $lastResult, private readonly Named $named)
    {
    }

    #[Then('/^it is refused because (\\S+) (.+)$/')]
    public function itIsRefusedForAValue(string $field, string $problem): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, InvalidValue::class, 'Not refused for a value: ' . print_r($refusal, true));
        Assert::same($refusal->field, $field);
        Assert::startsWith($refusal->problem, $problem);
    }

    #[Then('/^it is refused: there is no such (.+)$/')]
    public function itIsRefusedAsNotFound(string $what): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, NotFound::class, 'Not refused as not found: ' . print_r($refusal, true));
        Assert::same($refusal->what, $what);
    }

    #[Then('it is refused: :title is deleted')]
    public function itIsRefusedAsDeleted(string $title): void
    {
        $refusal = $this->lastResult->value;
        Assert::isInstanceOf($refusal, MemoryIsDeleted::class, 'Not refused as deleted: ' . print_r($refusal, true));
        Assert::same($this->named->nameOf($refusal->memory->asString()), $title);
    }
}
