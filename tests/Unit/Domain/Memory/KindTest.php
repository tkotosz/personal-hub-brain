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
        foreach ([Kind::Note, Kind::Place, Kind::Context, Kind::Topic, Kind::Person, Kind::Contract] as $kind) {
            self::assertNull($kind->leadingService());
        }
        self::assertNull(Kind::Organization->leadingService());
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
}
