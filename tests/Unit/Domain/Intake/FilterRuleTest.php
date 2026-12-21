<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Intake;

use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Change;
use App\Domain\Intake\FilterRule;
use App\Domain\Intake\SenderPattern;
use App\Domain\Memory\Id;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Maker;
use App\Domain\Memory\Mind;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The edges of a filter rule's matching: a sender pattern's two forms, the subject, the service and kind. */
final class FilterRuleTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function senders(): iterable
    {
        yield 'the address itself' => ['ada@example.com', 'ada@example.com', true];
        yield 'the address in other case' => ['Ada@Example.com', 'ADA@example.COM', true];
        yield 'another address' => ['ada@example.com', 'bob@example.com', false];
        yield 'a host covers its addresses' => ['@example.com', 'bob@example.com', true];
        yield 'a host in other case' => ['@Example.com', 'bob@EXAMPLE.com', true];
        yield 'a host covers the hosts below it' => ['@example.com', 'bob@mail.example.com', true];
        yield 'a host written without @' => ['example.com', 'bob@example.com', true];
        yield 'a host is not a suffix of a longer name' => ['@example.com', 'bob@notexample.com', false];
    }

    #[DataProvider('senders')]
    public function testASenderPatternMatches(string $pattern, string $sender, bool $matches): void
    {
        $made = SenderPattern::from($pattern);

        self::assertInstanceOf(SenderPattern::class, $made);
        self::assertSame($matches, $made->matches($sender));
    }

    /** @return iterable<string, array{string}> */
    public static function notPatterns(): iterable
    {
        yield 'empty' => [''];
        yield 'no host' => ['ada@'];
        yield 'a host without a dot' => ['@localhost'];
        yield 'two at signs' => ['a@b@example.com'];
        yield 'a space in the address' => ['a b@example.com'];
    }

    #[DataProvider('notPatterns')]
    public function testASenderPatternThatIsNeitherAnAddressNorAHostIsRefused(string $text): void
    {
        self::assertInstanceOf(InvalidValue::class, SenderPattern::from($text));
    }

    public function testTheSubjectIsMatchedInTheSmallCopyElseTheTitle(): void
    {
        $rule = self::rule('mail', Kind::Mail, null, 'invoice');

        self::assertTrue($rule->appliesTo(self::mail('Re: Your INVOICE', ['subject' => 'Your INVOICE'])));
        self::assertFalse($rule->appliesTo(self::mail('Invoice', ['subject' => 'Hello'])));
        self::assertTrue($rule->appliesTo(self::mail('Your invoice', [])));
    }

    public function testAnotherServiceOrKindIsNotCovered(): void
    {
        self::assertFalse(self::rule('other', Kind::Mail, null, null)->appliesTo(self::mail('Hello', [])));
        self::assertFalse(self::rule('mail', Kind::Note, null, null)->appliesTo(self::mail('Hello', [])));
    }

    public function testASenderRuleNeedsASender(): void
    {
        $rule = self::rule('mail', Kind::Note, '@example.com', null);
        $note = self::mail('Hello', [], Kind::Note);

        self::assertFalse($rule->appliesTo($note));
    }

    private static function rule(string $service, Kind $kind, ?string $sender, ?string $subject): FilterRule
    {
        $pattern = $sender === null ? null : SenderPattern::from($sender);
        $id = Id::from('00000000-0000-7000-9000-000000000001');
        if ($pattern instanceof InvalidValue || $id instanceof InvalidValue) {
            throw new LogicException('Bad test data');
        }

        $at = new DateTimeImmutable('2026-12-20T10:00:00Z');

        return new FilterRule($id, $service, $kind, $pattern, $subject, true, 'a reason', Maker::Owner, $at);
    }

    /** @param array<string, mixed> $smallCopy */
    private static function mail(string $title, array $smallCopy, Kind $kind = Kind::Mail): Candidate
    {
        $id = Id::from('00000000-0000-7000-a000-000000000001');
        if ($id instanceof InvalidValue) {
            throw new LogicException('Bad test data');
        }

        return Candidate::arrived(
            $id,
            Mind::Owner,
            'p-1',
            'mail',
            'm-1',
            new CandidateMessage(
                Change::Observed,
                $kind,
                $title,
                null,
                null,
                null,
                ['from' => ['address' => 'ada@example.com']],
                'hub://mail/m-1',
                $smallCopy,
                [],
                null,
            ),
            'hash',
            new DateTimeImmutable('2026-12-20T08:00:00+00:00'),
        );
    }
}
