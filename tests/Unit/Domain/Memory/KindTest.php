<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\InvalidValue;
use App\Domain\Memory\Kind;
use PHPUnit\Framework\TestCase;

/** The rules a kind has for its properties. */
final class KindTest extends TestCase
{
    public function testAnActivitysSportIsText(): void
    {
        $notText = new InvalidValue('properties', 'of an activity: "sport" is not text (running, cycling...)');

        self::assertEquals($notText, Kind::Activity->propertiesProblem(['sport' => 42]));
        self::assertEquals($notText, Kind::Activity->propertiesProblem(['sport' => ' ']));
        self::assertEquals(
            new InvalidValue('properties', 'of an activity need its sport'),
            Kind::Activity->propertiesProblem(['distance_m' => 4200]),
        );
        self::assertNull(Kind::Activity->propertiesProblem(['sport' => 'walking']));
    }

    public function testAPersonsBirthdayIsADayOfTheYear(): void
    {
        $notADay = new InvalidValue('properties', 'of a person: "birthday" is not a day of the year as MM-DD (01-09)');

        self::assertNull(Kind::Person->propertiesProblem([]));
        self::assertNull(Kind::Person->propertiesProblem(['birthday' => '01-09', 'nickname' => 'Kati']));
        self::assertNull(Kind::Person->propertiesProblem(['birthday' => '02-29']));
        self::assertNull(Kind::Person->propertiesProblem(['birthday' => '12-31']));
        $notDays = ['02-30', '13-01', '00-10', '04-31', '1-9', '001-09', '01-09 ', '1996-01-09', '', null, 109];
        foreach ($notDays as $birthday) {
            self::assertEquals($notADay, Kind::Person->propertiesProblem(['birthday' => $birthday]));
        }
    }

    public function testAPersonsBirthYearIsAWholeNumberFrom1900(): void
    {
        $notAYear = new InvalidValue('properties', 'of a person: "birth_year" is not a year, 1900 or later');

        self::assertNull(Kind::Person->propertiesProblem(['birth_year' => 1900]));
        self::assertNull(Kind::Person->propertiesProblem(['birthday' => '06-23', 'birth_year' => 1996]));
        foreach ([1899, 1996.0, '1996', null] as $year) {
            self::assertEquals($notAYear, Kind::Person->propertiesProblem(['birth_year' => $year]));
        }
    }

    public function testActivitiesAndMailsAreLedByTheirHubService(): void
    {
        self::assertSame('activities', Kind::Activity->leadingService());
        self::assertSame('mail', Kind::Mail->leadingService());
        $led = [Kind::Activity, Kind::Mail];
        foreach (array_filter(Kind::cases(), static fn (Kind $kind): bool => !in_array($kind, $led, true)) as $kind) {
            self::assertNull($kind->leadingService());
        }
    }

    public function testAContractsNumberIsTextWhenGiven(): void
    {
        $notText = new InvalidValue('properties', 'of a contract: "number" is not text as the provider writes it');

        self::assertNull(Kind::Contract->propertiesProblem([]));
        self::assertNull(Kind::Contract->propertiesProblem(['number' => '0090000000001', 'premium' => 72480]));
        self::assertNull(Kind::Contract->propertiesProblem(['number' => "\t"]));
        foreach (['', '  ', 90000000001, null] as $number) {
            self::assertEquals($notText, Kind::Contract->propertiesProblem(['number' => $number]));
        }
        self::assertNull(Kind::Organization->propertiesProblem(['number' => 1]));
    }

    public function testACouponsBarcodeIsTextWithItsFormat(): void
    {
        self::assertNull(Kind::Coupon->propertiesProblem([]));
        foreach (['code128', 'ean13', 'qr'] as $format) {
            self::assertNull(Kind::Coupon->propertiesProblem(['barcode' => '0012', 'barcode_format' => $format]));
        }
        foreach (['', '  ', 12, null] as $barcode) {
            self::assertEquals(
                new InvalidValue('properties', 'of a coupon: "barcode" is not the text the barcode holds'),
                Kind::Coupon->propertiesProblem(['barcode' => $barcode, 'barcode_format' => 'qr']),
            );
        }
        foreach (['upc', 'QR', '', null, 1] as $format) {
            self::assertEquals(
                new InvalidValue('properties', 'of a coupon: "barcode_format" is not one of code128, ean13, qr'),
                Kind::Coupon->propertiesProblem(['barcode' => '0012', 'barcode_format' => $format]),
            );
        }
        $apart = new InvalidValue('properties', 'of a coupon: "barcode" and "barcode_format" go together');
        self::assertEquals($apart, Kind::Coupon->propertiesProblem(['barcode' => '0012']));
        self::assertEquals($apart, Kind::Coupon->propertiesProblem(['barcode_format' => 'qr']));
    }

    public function testACouponsMinimumSpendIsAWholeNumber(): void
    {
        $notWhole = new InvalidValue('properties', 'of a coupon: "minimum_spend" is not a whole number, 0 or more');

        self::assertNull(Kind::Coupon->propertiesProblem(['minimum_spend' => 0, 'discount' => 500]));
        foreach ([-1, 99.5, '5000', null] as $minimum) {
            self::assertEquals($notWhole, Kind::Coupon->propertiesProblem(['minimum_spend' => $minimum]));
        }
    }

    public function testACouponIsForThePaperOneOnlyOrNot(): void
    {
        $notBoolean = new InvalidValue('properties', 'of a coupon: "paper_only" is not true or false');

        self::assertNull(Kind::Coupon->propertiesProblem(['paper_only' => true]));
        self::assertNull(Kind::Coupon->propertiesProblem(['paper_only' => false]));
        foreach ([1, 'true', null] as $paperOnly) {
            self::assertEquals($notBoolean, Kind::Coupon->propertiesProblem(['paper_only' => $paperOnly]));
        }
    }

    public function testACouponWasUsedOnADay(): void
    {
        $notADay = new InvalidValue(
            'properties',
            'of a coupon: "used_on" is not a day as YYYY-MM-DD (2026-01-09)',
        );

        self::assertNull(Kind::Coupon->propertiesProblem(['used_on' => '2026-01-09']));
        self::assertNull(Kind::Coupon->propertiesProblem(['used_on' => '2028-02-29']));
        self::assertNull(Kind::Coupon->propertiesProblem(['used_on' => '1000-01-01']));
        $notDays = ['2026-02-29', '2026-13-01', '0999-12-31', '2026-1-9', '2026-01-09T10:00:00Z', '01-09', ''];
        foreach ([...$notDays, null, 2026] as $day) {
            self::assertEquals($notADay, Kind::Coupon->propertiesProblem(['used_on' => $day]));
        }
    }
}
