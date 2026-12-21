<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Http\GraphQL;

use App\Application\Shared\Data\By;
use App\Domain\Memory\Maker;
use App\Presentation\Http\GraphQL\Caller;
use App\Presentation\Http\GraphQL\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The maker a client's name stands for. */
final class CallerTest extends TestCase
{
    /** @return iterable<string, array{?string, Maker}> */
    public static function clients(): iterable
    {
        yield 'claude' => ['claude', Maker::Claude];
        yield 'automations' => ['automations', Maker::Automations];
        yield 'the admin app' => ['admin-app', Maker::Owner];
        yield 'an unknown client' => ['something-else', Maker::Owner];
        yield 'an empty header' => ['  ', Maker::Owner];
        yield 'no header' => [null, Maker::Owner];
        yield 'a padded name' => [' claude ', Maker::Claude];
    }

    #[DataProvider('clients')]
    public function testTheClientIsTheMaker(?string $header, Maker $maker): void
    {
        self::assertEquals(
            new By($maker, 'the phone', 'a reason'),
            new Caller()->by(Client::named($header), 'the phone', 'a reason'),
        );
    }
}
