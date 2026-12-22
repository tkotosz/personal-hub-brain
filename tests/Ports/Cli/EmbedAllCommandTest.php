<?php

declare(strict_types=1);

namespace App\Tests\Ports\Cli;

use App\Application\EmbedAllAgain\Data\AllMarked;
use App\Application\EmbedAllAgain\Data\EverythingToEmbed;
use App\Application\EmbedAllAgain\EmbedAllAgain;
use App\Presentation\Cli\EmbedAll\RunEmbedAll;
use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tkotosz\Container\Container;
use Turnout\Console\Message;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/** A port test of `brain:embed-all`: the use case run for every memory, how many were marked told, a failure thrown. */
final class EmbedAllCommandTest extends TestCase
{
    public function testHowManyMemoriesWereMarkedIsTold(): void
    {
        $embedAll = StandIn::giving(new AllMarked(1250));

        $outcome = self::embedAll($embedAll);

        self::assertInstanceOf(EverythingToEmbed::class, $embedAll->received());
        self::assertSame(Outcome::SUCCESS, $outcome->code);
        self::assertSame(
            [['1250 memories marked to embed again.', 'The worker embeds them, a batch at a time.']],
            array_map(static fn (Message $message): array => $message->lines, $outcome->messages),
        );
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $this->expectException(RuntimeException::class);

        self::embedAll(StandIn::giving(new BrokenPipe(new RuntimeException('database down'), 'Embed all again')));
    }

    private static function embedAll(StandIn $embedAll): Outcome
    {
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)
                ->with([EmbedAllAgain::class => $embedAll]),
        ]);

        return $container->get(RunEmbedAll::class)(new NoInput());
    }
}
