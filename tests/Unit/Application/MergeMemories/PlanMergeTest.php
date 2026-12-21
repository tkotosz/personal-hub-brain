<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\MergeMemories;

use App\Application\CreateMemory\CreateMemory;
use App\Application\CreateMemory\Data\NewMemory;
use App\Application\LinkMemories\Data\LinkToMake;
use App\Application\LinkMemories\LinkMemories;
use App\Application\MergeMemories\Component\PlanMerge;
use App\Application\MergeMemories\Data\MemoriesToMerge;
use App\Application\MergeMemories\Data\MergePlan;
use App\Application\Shared\Data\By;
use App\Application\Shared\Data\Recorded;
use App\Domain\ChangeLog\RowChange;
use App\Domain\ChangeLog\Table;
use App\Domain\Memory\Maker;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Tkotosz\Container\Container;
use Turnout\Pipelines;

/** The edges of the merge's plan: what it does to rows that point at the memory merged, and to links. */
final class PlanMergeTest extends TestCase
{
    public function testARelatedLinkTheMemoryKeptHasTheOtherWayRoundIsNotDoubled(): void
    {
        $container = TestContainer::create();
        $kept = self::make($container, 'topic', 'Water meter');
        $gone = self::make($container, 'topic', 'Vízóra');
        $flat = self::make($container, 'topic', 'The flat');
        self::link($container, $flat, 'related', $kept);
        self::link($container, $gone, 'related', $flat);

        $plan = self::plan($container, $kept, $gone);

        self::assertSame(0, $plan->summary->links);
        self::assertSame(['link related "The flat": "Water meter" has it already'], $plan->summary->dropped);
        self::assertCount(1, self::changes($plan, Table::Links, removed: true));
    }

    public function testTheMemoryKeptPointingAtTheMemoryMergedPointsNowhere(): void
    {
        $container = TestContainer::create();
        $gone = self::make($container, 'place', 'Örs');
        $kept = self::made($container, new NewMemory(
            new By(Maker::Owner),
            'owner',
            'place',
            'Örs vezér tere',
            'the owner said so',
            happenedIn: $gone,
        ));

        $plan = self::plan($container, $kept, $gone);

        $update = self::changes($plan, Table::Memories, kept: $kept)[0];
        self::assertNotNull($update->before);
        self::assertSame(substr($gone, strlen('owner/')), $update->before['happened_in_id']);
        self::assertNotNull($update->after);
        self::assertNull($update->after['happened_in_id']);
        self::assertSame(0, $plan->summary->pointing);
    }

    public function testAPlanIsMadeForAPreviewAsForAMergeAndSaysThatItIsOne(): void
    {
        $container = TestContainer::create();
        $kept = self::make($container, 'note', 'Water meter');
        $gone = self::make($container, 'note', 'Vízóra');

        $preview = $container->get(PlanMerge::class)(new MemoriesToMerge(new By(Maker::Owner), $kept, $gone, true));
        $merge = self::plan($container, $kept, $gone);

        self::assertInstanceOf(MergePlan::class, $preview);
        self::assertTrue($preview->preview);
        self::assertFalse($merge->preview);
        self::assertCount(count($merge->changes), $preview->changes);
        self::assertSame('merge note "Vízóra" into "Water meter"', $merge->reason);
    }

    private static function plan(Container $container, string $kept, string $gone): MergePlan
    {
        $plan = $container->get(PlanMerge::class)(new MemoriesToMerge(new By(Maker::Owner), $kept, $gone, false));
        self::assertInstanceOf(MergePlan::class, $plan, print_r($plan, true));

        return $plan;
    }

    /** @return list<RowChange> */
    private static function changes(MergePlan $plan, Table $table, bool $removed = false, ?string $kept = null): array
    {
        return array_values(array_filter(
            $plan->changes,
            static fn (RowChange $change): bool => $change->key->table === $table
                && ($removed ? $change->after === null : true)
                && ($kept === null || "owner/{$change->key->id->asString()}" === $kept),
        ));
    }

    private static function make(Container $container, string $kind, string $title): string
    {
        return self::made($container, new NewMemory(new By(Maker::Owner), 'owner', $kind, $title, 'the owner said so'));
    }

    private static function made(Container $container, NewMemory $memory): string
    {
        $made = $container->get(Pipelines::class)->run(CreateMemory::class, $memory);
        self::assertInstanceOf(Recorded::class, $made, print_r($made, true));

        return $made->ref;
    }

    private static function link(Container $container, string $from, string $type, string $to): void
    {
        $made = $container->get(Pipelines::class)->run(
            LinkMemories::class,
            new LinkToMake(new By(Maker::Owner), $from, $to, $type),
        );
        self::assertInstanceOf(Recorded::class, $made, print_r($made, true));
    }
}
