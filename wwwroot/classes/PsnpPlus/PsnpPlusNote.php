<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use PSN100\Game\Game;
use PSN100\Html;

/**
 * What PSNP+ says about a game, such as when its servers were closed.
 */
final readonly class PsnpPlusNote
{
    /**
     * @param list<Game> $versions the versions of the merged game that it's about. None when it's about all of them.
     */
    public function __construct(private string $text, public array $versions = [])
    {
    }

    /**
     * The text as HTML. It can have links that are written as [text](address).
     */
    #[\NoDiscard]
    public function render(): string
    {
        $text = Html::escape($this->text);

        return preg_replace(
            '~\[([^\]]+)]\(\s*(https?://[^)\s]+)\s*\)~i',
            '<a href="$2" target="_blank" rel="noopener">$1</a>',
            $text
        ) ?? $text;
    }
}
