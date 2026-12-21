<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Infrastructure\Memory\InMemoryMemoryStore;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;

/**
 * End to end, through the booted kernel: a memory made over GraphQL is announced (the in-memory
 * store lists what the PostgreSQL one records in the outbox) and its search document sent. What
 * is announced for each change is the features'.
 */
final class AnnouncementsTest extends TestCase
{
    public function testAMemoryMadeOverGraphQLIsAnnouncedAndSentToSearch(): void
    {
        $kernel = TestContainer::kernel();

        $id = GraphQLCalls::makeNote($kernel, 'Water meter');

        $announced = $kernel->container()->get(InMemoryMemoryStore::class)->announced();
        self::assertSame(
            [['brain.memory.created', $id], ['brain.searchDocument.updated', $id]],
            array_map(static fn ($a): array => [$a->type, $a->subject], $announced),
        );
        self::assertSame('Water meter', $announced[1]->data['title']);
        self::assertSame("/brain/memories/{$id}", $announced[1]->data['link']);
    }
}
