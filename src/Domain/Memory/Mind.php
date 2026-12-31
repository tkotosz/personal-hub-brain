<?php

declare(strict_types=1);

namespace App\Domain\Memory;

/**
 * One memory space: the owner's life, or what one agent knows from working with the owner. Every
 * memory belongs to one mind. Who reaches which minds is `Maker::minds()`.
 */
enum Mind: string
{
    case Owner = 'owner';
    case Claude = 'claude';
    case ChatGpt = 'chatgpt';
    case Gemini = 'gemini';
    case Muse = 'muse';
}
