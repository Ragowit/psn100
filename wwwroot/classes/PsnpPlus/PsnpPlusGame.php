<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

/**
 * What PSNP+ says about the unobtainable trophies of a game.
 */
final readonly class PsnpPlusGame
{
    /**
     * @param list<int> $trophies the numbers of them, where the first trophy of a game is 1. The number 0 stands for
     *     every trophy of the game.
     */
    public function __construct(public int $psnprofilesId, public array $trophies, public ?string $note = null)
    {
    }
}
