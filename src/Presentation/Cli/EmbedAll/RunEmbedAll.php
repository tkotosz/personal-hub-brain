<?php

declare(strict_types=1);

namespace App\Presentation\Cli\EmbedAll;

use App\Application\EmbedAllAgain\Data\AllMarked;
use App\Application\EmbedAllAgain\Data\EverythingToEmbed;
use App\Application\EmbedAllAgain\EmbedAllAgain;
use RuntimeException;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/** The marking run, how many memories wait to be embedded again told. */
final readonly class RunEmbedAll
{
    public function __construct(private Pipelines $pipelines)
    {
    }

    /** @throws RuntimeException the store is down */
    public function __invoke(NoInput $input): Outcome
    {
        $marked = $this->pipelines->run(EmbedAllAgain::class, new EverythingToEmbed());
        if (!$marked instanceof AllMarked) {
            throw new RuntimeException('The memories could not be marked', 0, $marked->exception);
        }

        return Outcome::success(
            "{$marked->memories} memories marked to embed again.",
            'The worker embeds them, a batch at a time.',
        );
    }
}
