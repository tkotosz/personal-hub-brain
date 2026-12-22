<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure\Postgres;

use App\Domain\Memory\Kind;
use App\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

use function Safe\json_decode;

/**
 * The kinds of memory and the properties the database takes for each (`brain_properties_valid`,
 * migrations/012-bookmarks.sql), on the tests' own database; and `Kind` takes the same ones.
 */
final class KindPropertiesTest extends TestCase
{
    private static ?PDO $pdo = null;

    public static function tearDownAfterClass(): void
    {
        if (self::$pdo !== null) {
            TestDatabase::drop(self::$pdo);
            self::$pdo = null;
        }
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function properties(): iterable
    {
        foreach (array_diff(array_column(Kind::cases(), 'value'), ['activity']) as $kind) {
            yield "a $kind without properties" => [$kind, '{}', true];
        }
        yield 'a note with any properties' => ['note', '{"pace": -1}', true];
        yield 'an organization with a number that is a number' => ['organization', '{"number": 1}', true];
        yield 'properties that are no object' => ['note', '[]', false];
        yield 'a reminder (automations keeps reminders)' => ['reminder', '{}', false];
        yield 'a kind not known' => ['recipe', '{}', false];

        yield 'activity: the sport and numbers'
            => ['activity', '{"sport": "cycling", "distance_m": 42000.5, "avg_hr": 0}', true];
        yield 'activity: the sport alone' => ['activity', '{"sport": "walking"}', true];
        yield 'activity: no sport' => ['activity', '{"distance_m": 42000}', false];
        yield 'activity: an empty sport' => ['activity', '{"sport": " "}', false];
        yield 'activity: a sport that is no text' => ['activity', '{"sport": 1}', false];
        yield 'activity: a property not listed' => ['activity', '{"sport": "cycling", "pace": 6}', false];
        yield 'activity: a number below 0' => ['activity', '{"sport": "cycling", "distance_m": -1}', false];
        yield 'activity: a number that is text' => ['activity', '{"sport": "cycling", "distance_m": "42"}', false];

        yield 'person: a birthday' => ['person', '{"birthday": "01-09"}', true];
        yield 'person: a birthday and its year' => ['person', '{"birthday": "06-23", "birth_year": 1996}', true];
        yield 'person: 29 February' => ['person', '{"birthday": "02-29"}', true];
        yield 'person: the last day of the year' => ['person', '{"birthday": "12-31"}', true];
        yield 'person: the first year' => ['person', '{"birth_year": 1900}', true];
        yield 'person: a property not checked' => ['person', '{"birthday": "01-09", "nickname": "Andi"}', true];
        yield 'person: 30 February' => ['person', '{"birthday": "02-30"}', false];
        yield 'person: 31 April' => ['person', '{"birthday": "04-31"}', false];
        yield 'person: month 13' => ['person', '{"birthday": "13-01"}', false];
        yield 'person: month 0' => ['person', '{"birthday": "00-10"}', false];
        yield 'person: one digit' => ['person', '{"birthday": "1-9"}', false];
        yield 'person: three digits' => ['person', '{"birthday": "001-09"}', false];
        yield 'person: nothing written' => ['person', '{"birthday": ""}', false];
        yield 'person: a whole date' => ['person', '{"birthday": "1996-01-09"}', false];
        yield 'person: letters' => ['person', '{"birthday": "ab-cd"}', false];
        yield 'person: a birthday that is null' => ['person', '{"birthday": null}', false];
        yield 'person: a birthday that is a number' => ['person', '{"birthday": 109}', false];
        yield 'person: a year before 1900' => ['person', '{"birth_year": 1899}', false];
        yield 'person: a year with a fraction' => ['person', '{"birth_year": 1996.5}', false];
        yield 'person: a year as text' => ['person', '{"birth_year": "1996"}', false];
        yield 'person: a year that is null' => ['person', '{"birth_year": null}', false];

        yield 'contract: a number' => ['contract', '{"number": "55500123"}', true];
        yield 'contract: leading zeros and letters' => ['contract', '{"number": "MFO-0012"}', true];
        yield 'contract: a tab' => ['contract', '{"number": "\\t"}', true];
        yield 'contract: a property not checked' => ['contract', '{"number": "1", "premium": 72480}', true];
        yield 'contract: empty' => ['contract', '{"number": ""}', false];
        yield 'contract: spaces' => ['contract', '{"number": "  "}', false];
        yield 'contract: a number that is a number' => ['contract', '{"number": 90000000001}', false];
        yield 'contract: a number that is null' => ['contract', '{"number": null}', false];

        yield 'bookmark: its site' => ['bookmark', '{"site": "example.com"}', true];
        yield 'coupon: everything' => ['coupon', '{"barcode": "0012345678905", "barcode_format": "ean13",'
            . ' "minimum_spend": 5000, "paper_only": true, "used_on": "2026-01-09"}', true];
        yield 'coupon: a property not checked' => ['coupon', '{"discount": -1}', true];
        yield 'coupon: code128' => ['coupon', '{"barcode": "A1", "barcode_format": "code128"}', true];
        yield 'coupon: qr' => ['coupon', '{"barcode": "A1", "barcode_format": "qr"}', true];
        yield 'coupon: a format not known' => ['coupon', '{"barcode": "A1", "barcode_format": "upc"}', false];
        yield 'coupon: a format that is null' => ['coupon', '{"barcode": "A1", "barcode_format": null}', false];
        yield 'coupon: a barcode without its format' => ['coupon', '{"barcode": "A1"}', false];
        yield 'coupon: a format without a barcode' => ['coupon', '{"barcode_format": "qr"}', false];
        yield 'coupon: an empty barcode' => ['coupon', '{"barcode": " ", "barcode_format": "qr"}', false];
        yield 'coupon: a barcode that is a number' => ['coupon', '{"barcode": 12, "barcode_format": "qr"}', false];
        yield 'coupon: a barcode that is null' => ['coupon', '{"barcode": null, "barcode_format": "qr"}', false];
        yield 'coupon: no least to spend' => ['coupon', '{"minimum_spend": 0}', true];
        yield 'coupon: a least to spend below 0' => ['coupon', '{"minimum_spend": -1}', false];
        yield 'coupon: a least to spend with a fraction' => ['coupon', '{"minimum_spend": 99.5}', false];
        yield 'coupon: a least to spend as text' => ['coupon', '{"minimum_spend": "5000"}', false];
        yield 'coupon: a least to spend that is null' => ['coupon', '{"minimum_spend": null}', false];
        yield 'coupon: the phone accepted' => ['coupon', '{"paper_only": false}', true];
        yield 'coupon: paper only as text' => ['coupon', '{"paper_only": "true"}', false];
        yield 'coupon: paper only that is null' => ['coupon', '{"paper_only": null}', false];
        yield 'coupon: used on 29 February' => ['coupon', '{"used_on": "2028-02-29"}', true];
        yield 'coupon: used on the last day of a year' => ['coupon', '{"used_on": "2026-12-31"}', true];
        yield 'coupon: used on 29 February of a common year' => ['coupon', '{"used_on": "2026-02-29"}', false];
        yield 'coupon: used on 31 April' => ['coupon', '{"used_on": "2026-04-31"}', false];
        yield 'coupon: used in the year 0' => ['coupon', '{"used_on": "0000-01-01"}', false];
        yield 'coupon: used on a day and a time' => ['coupon', '{"used_on": "2026-01-09T10:00:00Z"}', false];
        yield 'coupon: used on a day that is null' => ['coupon', '{"used_on": null}', false];
        yield 'coupon: used on a number' => ['coupon', '{"used_on": 20260109}', false];
    }

    #[DataProvider('properties')]
    public function testTheDatabaseChecksAKindsProperties(string $kind, string $properties, bool $valid): void
    {
        self::$pdo ??= TestDatabase::migrated();
        $statement = self::$pdo->prepare('SELECT brain_properties_valid(?, ?::jsonb)::int');
        $statement->execute([$kind, $properties]);

        self::assertSame($valid ? 1 : 0, $statement->fetchColumn());
    }

    #[DataProvider('properties')]
    public function testKindTakesWhatTheDatabaseTakes(string $kind, string $properties, bool $valid): void
    {
        $object = json_decode($properties);
        $known = Kind::tryFrom($kind);
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($properties, true);

        self::assertSame(
            $valid,
            $known !== null && $object instanceof stdClass && $known->propertiesProblem($decoded) === null,
        );
    }
}
