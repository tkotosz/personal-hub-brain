<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\EmbedText;

use App\Application\EmbedText\Component\Embed;
use App\Application\EmbedText\Data\TextToEmbed;
use App\Domain\Memory\InvalidValue;
use App\Tests\Support\TestTextModel;
use PHPUnit\Framework\TestCase;

final class EmbedTest extends TestCase
{
    public function testATextOfSpacesAloneIsNothingToEmbed(): void
    {
        $model = new TestTextModel();

        self::assertEquals(
            new InvalidValue('text', 'is empty: there is nothing to embed'),
            new Embed($model)(new TextToEmbed('passage', " \n\t ")),
        );
        self::assertSame([], $model->texts);
    }
}
