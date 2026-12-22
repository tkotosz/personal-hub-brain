<?php

declare(strict_types=1);

namespace App\Domain\Intake;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Json;
use App\Domain\Memory\Kind;
use App\Domain\Memory\Moment;
use App\Domain\Memory\Shape;
use DateTimeImmutable;

/**
 * What a hub service proposes about one of its records: what happened to it (observed, deleted),
 * the candidate memory (kind, title, when it happened, its shape, its properties) and the reference
 * (the address `hub://<service>/<recordId>`, the small copy). A deletion carries the identity alone.
 * Kept as JSON.
 *
 * A record may bring its text as evidence (a note's text, a mail's plain-text body): a memory kept
 * from it keeps the text word for word, and search finds it by it.
 */
final readonly class CandidateMessage
{
    /** The title of a proposal that has none. */
    public const string NO_TITLE = '(no title)';

    /**
     * @param array<string, mixed> $properties
     * @param array<string, mixed> $smallCopy
     * @param list<string> $aliases
     */
    public function __construct(
        public Change $change,
        public Kind $kind,
        public string $title,
        public ?DateTimeImmutable $happenedFrom,
        public ?DateTimeImmutable $happenedTo,
        public ?Shape $shape,
        public array $properties,
        public string $address,
        public array $smallCopy,
        public array $aliases,
        public ?string $evidence,
    ) {
    }

    /** The reference of a record of a hub service: `hub://<service>/<recordId>`. */
    public static function addressOf(string $service, string $recordId): string
    {
        return "hub://{$service}/{$recordId}";
    }

    /** The sender's address, for a mail (`properties.from.address`); null for anything else. */
    public function sender(): ?string
    {
        $from = $this->properties['from'] ?? null;
        $address = is_array($from) ? ($from['address'] ?? null) : null;

        return $this->kind === Kind::Mail && is_string($address) && $address !== '' ? $address : null;
    }

    /** The same message without its text (once its candidate is decided: a kept memory holds it). */
    public function withoutEvidence(): self
    {
        return new self(
            $this->change,
            $this->kind,
            $this->title,
            $this->happenedFrom,
            $this->happenedTo,
            $this->shape,
            $this->properties,
            $this->address,
            $this->smallCopy,
            $this->aliases,
            null,
        );
    }

    /**
     * The same message reduced to its reference: its title is the address, and its properties
     * (a mail's sender), small copy, aliases and text are gone.
     */
    public function emptied(): self
    {
        return new self(
            $this->change,
            $this->kind,
            $this->address,
            $this->happenedFrom,
            $this->happenedTo,
            $this->shape,
            [],
            $this->address,
            [],
            [],
            null,
        );
    }

    /** Whether it is reduced to its reference already: nothing is left to drop (its title alone doesn't tell). */
    public function isEmptied(): bool
    {
        return $this->toJson() === $this->emptied()->toJson();
    }

    /** @return array<string, mixed> */
    public function toJson(): array
    {
        return Json::object([
            'change' => $this->change->value,
            'kind' => $this->kind->value,
            'title' => $this->title,
            'happened_from' => $this->happenedFrom === null ? null : Moment::write($this->happenedFrom),
            'happened_to' => $this->happenedTo === null ? null : Moment::write($this->happenedTo),
            'shape' => $this->shape?->asGeoJson(),
            'properties' => $this->properties,
            'address' => $this->address,
            'small_copy' => $this->smallCopy,
            ...($this->aliases === [] ? [] : ['aliases' => $this->aliases]),
            ...($this->evidence === null ? [] : ['evidence' => $this->evidence]),
        ]);
    }

    /** @param array<mixed> $json */
    public static function fromJson(array $json): self|InvalidValue
    {
        $change = Change::tryFrom(self::text($json, 'change') ?? '');
        if ($change === null) {
            return new InvalidValue('message', 'says no change: observed or deleted');
        }
        $kind = Kind::tryFrom(self::text($json, 'kind') ?? '');
        if ($kind === null) {
            return new InvalidValue('message', 'names no kind of memory');
        }
        $title = trim(self::text($json, 'title') ?? '');
        $address = trim(self::text($json, 'address') ?? '');
        if ($title === '' || $address === '') {
            return new InvalidValue('message', 'has no title or no address');
        }
        $from = self::moment($json, 'happened_from');
        $to = self::moment($json, 'happened_to');
        if ($from instanceof InvalidValue || $to instanceof InvalidValue) {
            return $from instanceof InvalidValue ? $from : $to;
        }
        $shape = self::text($json, 'shape');
        $shape = $shape === null ? null : Shape::from($shape, 'shape');
        if ($shape instanceof InvalidValue) {
            return $shape;
        }

        return new self(
            $change,
            $kind,
            $title,
            $from,
            $to,
            $shape,
            self::object($json, 'properties'),
            $address,
            self::object($json, 'small_copy'),
            array_values(array_filter(
                is_array($json['aliases'] ?? null) ? $json['aliases'] : [],
                static fn (mixed $alias): bool => is_string($alias) && trim($alias) !== '',
            )),
            self::text($json, 'evidence'),
        );
    }

    /** @param array<mixed> $json */
    private static function text(array $json, string $key): ?string
    {
        return is_string($json[$key] ?? null) ? $json[$key] : null;
    }

    /** @param array<mixed> $json */
    private static function moment(array $json, string $key): DateTimeImmutable|InvalidValue|null
    {
        $moment = self::text($json, $key);

        return $moment === null ? null : Moment::read($moment, $key);
    }

    /**
     * @param array<mixed> $json
     * @return array<string, mixed>
     */
    private static function object(array $json, string $key): array
    {
        $value = $json[$key] ?? null;

        return is_array($value) && !array_is_list($value) ? Json::object($value) : [];
    }
}
