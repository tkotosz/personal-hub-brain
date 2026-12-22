<?php

declare(strict_types=1);

namespace App\Domain\Memory;

use DateTimeImmutable;

/**
 * The kinds of memory, listed here. The database knows the same list and the same property rules
 * (migrations, `brain_properties_valid`): a kind is added, or its rules changed, in both places.
 * A kind without rules takes any properties. A kind may name its leading service: the hub service
 * whose references (`hub://<service>/…`) fill its locked fields.
 */
enum Kind: string
{
    /** something written down */
    case Note = 'note';
    /** a place memories happen in (a country, a restaurant), with an outline or a point */
    case Place = 'place';
    /** a context memories are made in (the server, the phone); no shape */
    case Context = 'context';
    /** what memories are about ("the bike"), linked to */
    case Topic = 'topic';
    /** something the owner did and recorded (a ride, a walk), from the activities service */
    case Activity = 'activity';
    /** a message of the owner's mailbox, from the mail service: one memory per message */
    case Mail = 'mail';
    /** someone the owner knows: the full name as the title, a birthday (and its year) when known */
    case Person = 'person';
    /** an agreement running over time with an outside party (a loan, a policy), its term as its when */
    case Contract = 'contract';
    /** a company or an authority on the other side of contracts (a bank, an insurer, the tax office) */
    case Organization = 'organization';
    /** a store's coupon, valid for the time that is its when; its barcode to show at the till */
    case Coupon = 'coupon';
    /** a web page kept to find again (an article, a video, a shop): its address is its reference */
    case Bookmark = 'bookmark';

    /** An activity's properties: the sport is required, every other one is a number, 0 or more. */
    public const array ACTIVITY_NUMBERS = [
        'distance_m', 'elapsed_s', 'moving_s', 'elevation_gain_m', 'elevation_loss_m', 'avg_speed_mps',
        'max_speed_mps', 'avg_hr', 'max_hr', 'calories',
    ];

    /** The barcodes a coupon may have. */
    public const array BARCODE_FORMATS = ['code128', 'ean13', 'qr'];

    /** The refusal of a name that is no kind: the name given, and the kinds there are. */
    public static function refused(string $name): InvalidValue
    {
        return new InvalidValue(
            'kind',
            "\"{$name}\" is not a kind: " . implode(', ', array_column(self::cases(), 'value')),
        );
    }

    /** The hub service whose references lead this kind (`hub://<service>/…`); null when no service leads it. */
    public function leadingService(): ?string
    {
        return match ($this) {
            self::Activity => 'activities',
            self::Mail => 'mail',
            default => null,
        };
    }

    /**
     * Whether these properties suit the kind: null when they do, else the problem.
     *
     * @param array<string, mixed> $properties
     */
    public function propertiesProblem(array $properties): ?InvalidValue
    {
        return match ($this) {
            self::Activity => self::activityProblem($properties),
            self::Person => self::personProblem($properties),
            self::Contract => self::contractProblem($properties),
            self::Coupon => self::couponProblem($properties),
            default => null,
        };
    }

    /**
     * A person's birthday, when given, is a day of the year as MM-DD (02-29 too); the year of their
     * birth, when given, a whole number from 1900. Other properties are not checked.
     *
     * @param array<string, mixed> $properties
     */
    private static function personProblem(array $properties): ?InvalidValue
    {
        if (array_key_exists('birthday', $properties) && !self::isDayOfTheYear($properties['birthday'])) {
            return new InvalidValue('properties', 'of a person: "birthday" is not a day of the year as MM-DD (01-09)');
        }
        $year = $properties['birth_year'] ?? null;
        if (array_key_exists('birth_year', $properties) && (!is_int($year) || $year < 1900)) {
            return new InvalidValue('properties', 'of a person: "birth_year" is not a year, 1900 or later');
        }

        return null;
    }

    /**
     * A contract's number, when given, is text as the provider writes it, not empty. Other
     * properties are not checked.
     *
     * @param array<string, mixed> $properties
     */
    private static function contractProblem(array $properties): ?InvalidValue
    {
        $number = $properties['number'] ?? null;
        if (array_key_exists('number', $properties) && (!is_string($number) || trim($number, ' ') === '')) {
            return new InvalidValue('properties', 'of a contract: "number" is not text as the provider writes it');
        }

        return null;
    }

    /**
     * A coupon's barcode, when given, is the text it holds, not empty, with its format; the least to
     * spend a whole number, 0 or more; whether only the paper one is accepted true or false; the day
     * it was used YYYY-MM-DD. Other properties are not checked.
     *
     * @param array<string, mixed> $properties
     */
    private static function couponProblem(array $properties): ?InvalidValue
    {
        $barcode = $properties['barcode'] ?? null;
        if (array_key_exists('barcode', $properties) && (!is_string($barcode) || trim($barcode, ' ') === '')) {
            return new InvalidValue('properties', 'of a coupon: "barcode" is not the text the barcode holds');
        }
        $format = $properties['barcode_format'] ?? null;
        if (array_key_exists('barcode_format', $properties) && !in_array($format, self::BARCODE_FORMATS, true)) {
            return new InvalidValue('properties', 'of a coupon: "barcode_format" is not one of '
                . implode(', ', self::BARCODE_FORMATS));
        }
        if (($barcode === null) !== ($format === null)) {
            return new InvalidValue('properties', 'of a coupon: "barcode" and "barcode_format" go together');
        }
        $minimum = $properties['minimum_spend'] ?? null;
        if (array_key_exists('minimum_spend', $properties) && (!is_int($minimum) || $minimum < 0)) {
            return new InvalidValue('properties', 'of a coupon: "minimum_spend" is not a whole number, 0 or more');
        }
        if (array_key_exists('paper_only', $properties) && !is_bool($properties['paper_only'])) {
            return new InvalidValue('properties', 'of a coupon: "paper_only" is not true or false');
        }
        if (array_key_exists('used_on', $properties) && !self::isDay($properties['used_on'])) {
            return new InvalidValue('properties', 'of a coupon: "used_on" is not a day as YYYY-MM-DD (2026-01-09)');
        }

        return null;
    }

    /** Whether this is YYYY-MM-DD naming a day that exists, in the year 1000 or later. */
    private static function isDay(mixed $day): bool
    {
        $parsed = is_string($day) ? DateTimeImmutable::createFromFormat('!Y-m-d', $day) : false;

        return $parsed !== false && $parsed->format('Y-m-d') === $day && $day >= '1000-01-01';
    }

    /** Whether this is MM-DD naming a day that is in some year: a day of 2000, which has a 29 February. */
    private static function isDayOfTheYear(mixed $day): bool
    {
        $parsed = is_string($day) ? DateTimeImmutable::createFromFormat('!Y-m-d', "2000-{$day}") : false;

        return $parsed !== false && $parsed->format('m-d') === $day;
    }

    /** @param array<string, mixed> $properties */
    private static function activityProblem(array $properties): ?InvalidValue
    {
        $sport = $properties['sport'] ?? null;
        if ($sport === null) {
            return new InvalidValue('properties', 'of an activity need its sport');
        }
        if (!is_string($sport) || trim($sport) === '') {
            return new InvalidValue('properties', 'of an activity: "sport" is not text (running, cycling...)');
        }
        foreach ($properties as $name => $value) {
            if ($name === 'sport') {
                continue;
            }
            if (!in_array($name, self::ACTIVITY_NUMBERS, true)) {
                return new InvalidValue('properties', "of an activity have no \"{$name}\": sport, "
                    . implode(', ', self::ACTIVITY_NUMBERS));
            }
            if (!(is_int($value) || is_float($value)) || $value < 0) {
                return new InvalidValue('properties', "of an activity: \"{$name}\" is not a number, 0 or more");
            }
        }

        return null;
    }
}
