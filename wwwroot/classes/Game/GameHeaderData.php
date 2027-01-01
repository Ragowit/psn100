<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\Igdb\IgdbGameInfo;
use PSN100\PsnpPlus\PsnpPlusNote;

/**
 * What the header of a game's pages shows besides the game itself.
 */
final readonly class GameHeaderData
{
    /**
     * @param ?Game $parentGame the game that this one is merged into
     * @param list<Game> $stacks the games that are merged into this one
     * @param list<Game> $replacements the games to play instead of this one
     * @param list<Game> $replacedGames the games that this one replaces
     * @param list<PsnpPlusNote> $psnpPlusNotes
     */
    public function __construct(
        public ?Game $parentGame = null,
        public array $stacks = [],
        public array $replacements = [],
        public array $replacedGames = [],
        public int $unobtainableTrophyCount = 0,
        public array $psnpPlusNotes = [],
        public ?IgdbGameInfo $igdbGameInfo = null,
    ) {
    }
}
