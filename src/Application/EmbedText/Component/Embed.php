<?php

declare(strict_types=1);

namespace App\Application\EmbedText\Component;

use App\Application\EmbedText\Data\TextToEmbed;
use App\Domain\Meaning\Embedding;
use App\Domain\Meaning\TextModel;
use App\Domain\Meaning\TextRole;
use App\Domain\Memory\InvalidValue;

/** The text checked (a role there is, something to embed), then made its vector by the model. */
final readonly class Embed
{
    public function __construct(private TextModel $model)
    {
    }

    public function __invoke(TextToEmbed $text): Embedding|InvalidValue
    {
        $role = TextRole::tryFrom($text->role);
        if ($role === null) {
            return new InvalidValue('role', "\"{$text->role}\" is not question or passage");
        }
        if (trim($text->text) === '') {
            return new InvalidValue('text', 'is empty: there is nothing to embed');
        }

        return $this->model->embed($role, $text->text);
    }
}
