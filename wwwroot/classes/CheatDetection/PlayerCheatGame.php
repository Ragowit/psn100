<?php

declare(strict_types=1);

/**
 * A game in which an active auto rule found irregular trophy data for a player.
 */
final readonly class PlayerCheatGame
{
    public function __construct(
        public string $npCommunicationId,
        public ?int $gameId,
        public string $gameName,
    ) {
    }
}
