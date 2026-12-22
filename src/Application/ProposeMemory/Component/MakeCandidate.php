<?php

declare(strict_types=1);

namespace App\Application\ProposeMemory\Component;

use App\Application\ProposeMemory\Data\MemoryProposal;
use App\Domain\Intake\Candidate;
use App\Domain\Intake\CandidateMessage;
use App\Domain\Intake\Candidates;
use App\Domain\Intake\Change;
use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Memory;
use App\Domain\Memory\Mind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Shape;
use App\Domain\Memory\TimeSpan;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use RuntimeException;

use function Safe\json_encode;
use function Safe\preg_match;

/**
 * The candidate a proposal makes, every field checked: waiting, arrived now, with the hash of the
 * proposal's canonical JSON (the same proposal sent again has the same hash). A deletion needs only
 * its identity (kind and source); an observed record's properties suit its kind. A kind a hub
 * service leads (an activity, a mail) is proposed only by that service.
 */
final readonly class MakeCandidate
{
    /** The longest proposal id and record id. */
    private const int LONGEST_ID = 200;

    public function __construct(private Candidates $candidates, private ClockInterface $clock)
    {
    }

    /** @throws RuntimeException no id can be made */
    public function __invoke(MemoryProposal $proposal): Candidate|InvalidValue
    {
        $problem = $this->identityProblem($proposal);
        if ($problem !== null) {
            return $problem;
        }
        $change = Change::tryFrom($proposal->change);
        $kind = Kind::tryFrom($proposal->kind);
        if ($change === null) {
            return new InvalidValue('change', "\"{$proposal->change}\" is not a change: observed or deleted");
        }
        if ($kind === null) {
            return Kind::refused($proposal->kind);
        }
        $leading = $kind->leadingService();
        if ($leading !== null && $leading !== $proposal->service) {
            return new InvalidValue(
                'kind',
                "{$kind->value} memories are proposed only by the {$leading} service, not by {$proposal->service}",
            );
        }
        $message = $this->message($proposal, $change, $kind);
        if ($message instanceof InvalidValue) {
            return $message;
        }

        return Candidate::arrived(
            $this->candidates->nextId(),
            Mind::Owner,
            $proposal->proposalId,
            $proposal->service,
            $proposal->recordId,
            $message,
            hash('sha256', json_encode(Json::canonical($message->toJson()))),
            $this->clock->now(),
        );
    }

    private function identityProblem(MemoryProposal $proposal): ?InvalidValue
    {
        if (trim($proposal->proposalId) === '' || mb_strlen($proposal->proposalId) > self::LONGEST_ID) {
            return new InvalidValue('proposal_id', 'is empty or longer than ' . self::LONGEST_ID . ' characters');
        }
        if (preg_match('/^[a-z0-9-]+$/', $proposal->service) !== 1) {
            return new InvalidValue('service', 'is not the name of a hub service: lowercase letters, digits and -');
        }
        if (trim($proposal->recordId) === '' || mb_strlen($proposal->recordId) > self::LONGEST_ID) {
            return new InvalidValue('record_id', 'is empty or longer than ' . self::LONGEST_ID . ' characters');
        }

        return null;
    }

    private function message(MemoryProposal $proposal, Change $change, Kind $kind): CandidateMessage|InvalidValue
    {
        $title = trim($proposal->title ?? '');
        if (mb_strlen($title) > Memory::LONGEST_TITLE) {
            return new InvalidValue('title', 'is longer than ' . Memory::LONGEST_TITLE . ' characters');
        }
        $times = $this->times($proposal);
        if ($times instanceof InvalidValue) {
            return $times;
        }
        $shape = $proposal->happenedShape === null ? null : Shape::from($proposal->happenedShape, 'happened_shape');
        if ($shape instanceof InvalidValue) {
            return $shape;
        }
        $properties = self::object('properties', $proposal->properties);
        if ($properties instanceof InvalidValue) {
            return $properties;
        }
        // a property given as null is left out: a rule passes null for what its record lacks
        $properties = array_filter($properties, static fn (mixed $value): bool => $value !== null);
        $smallCopy = self::object('small_copy', $proposal->smallCopy);
        if ($smallCopy instanceof InvalidValue) {
            return $smallCopy;
        }
        $aliases = self::aliases($proposal->aliases);
        if ($aliases instanceof InvalidValue) {
            return $aliases;
        }
        if ($change === Change::Observed) {
            $problem = $kind->propertiesProblem($properties);
            if ($problem !== null) {
                return $problem;
            }
        }

        return new CandidateMessage(
            $change,
            $kind,
            $title === '' ? CandidateMessage::NO_TITLE : $title,
            $times[0],
            $times[1],
            $shape,
            $properties,
            CandidateMessage::addressOf($proposal->service, $proposal->recordId),
            $smallCopy,
            $aliases,
            trim($proposal->evidence ?? '') === '' ? null : $proposal->evidence,
        );
    }

    /** @return array{DateTimeImmutable|null, DateTimeImmutable|null}|InvalidValue from and to; one moment gives only from */
    private function times(MemoryProposal $proposal): array|InvalidValue
    {
        $from = $proposal->happenedFrom === null ? null : Moment::given($proposal->happenedFrom, 'happened_from');
        $to = $proposal->happenedTo === null ? null : Moment::given($proposal->happenedTo, 'happened_to');
        if ($from instanceof InvalidValue || $to instanceof InvalidValue) {
            return $from instanceof InvalidValue ? $from : $to;
        }
        if ($from === null && $to !== null) {
            return new InvalidValue('happened_from', 'is empty while happened_to is set: give both, or one moment');
        }
        $to ??= $from;
        if ($from !== null) {
            $span = TimeSpan::between($from, $to);
            if ($span instanceof InvalidValue) {
                return $span;
            }
        }

        return [$from, $to];
    }

    /** @return array<string, mixed>|InvalidValue */
    private static function object(string $field, mixed $value): array|InvalidValue
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            return new InvalidValue($field, 'is not a JSON object');
        }

        return Json::object($value);
    }

    /** @return list<string>|InvalidValue */
    private static function aliases(mixed $value): array|InvalidValue
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            return new InvalidValue('aliases', 'is not a list of text');
        }
        $aliases = [];
        $seen = [];
        foreach ($value as $alias) {
            if (!is_string($alias)) {
                return new InvalidValue('aliases', 'is not a list of text');
            }
            // one spelling of a name is kept: the database holds a name once in any case
            if (trim($alias) !== '' && !in_array(mb_strtolower(trim($alias)), $seen, true)) {
                $seen[] = mb_strtolower(trim($alias));
                $aliases[] = trim($alias);
            }
        }

        return $aliases;
    }
}
