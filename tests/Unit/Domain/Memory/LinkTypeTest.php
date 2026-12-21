<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Memory;

use App\Domain\Memory\LinkType;
use PHPUnit\Framework\TestCase;

/** Which types say the same both ways, and which only a merge makes. */
final class LinkTypeTest extends TestCase
{
    public function testOnlyARelatedLinkSaysTheSameBothWays(): void
    {
        foreach (LinkType::cases() as $type) {
            self::assertSame($type === LinkType::Related, $type->isMutual());
        }
    }

    public function testOnlyAMergeMakesAMergedIntoLink(): void
    {
        foreach (LinkType::cases() as $type) {
            self::assertSame($type === LinkType::MergedInto, $type->isMadeByMerging());
        }
    }
}
