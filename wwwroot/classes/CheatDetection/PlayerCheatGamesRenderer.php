<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use Html;
use PlayerUrlBuilder;
use Utility;

require_once __DIR__ . '/../Html.php';
require_once __DIR__ . '/../PlayerUrlBuilder.php';
require_once __DIR__ . '/../Utility.php';

/**
 * Renders the game table rows shown on a flagged player's profile.
 */
final readonly class PlayerCheatGamesRenderer
{
    public function __construct(
        private Utility $utility,
    ) {
    }

    /**
     * @param list<PlayerCheatGame> $games
     */
    public function render(array $games, string $onlineId, int $columns): string
    {
        $html = sprintf(
            '<tr><td colspan="%d" class="text-center"><h3>Irregular trophy data was found in %s:</h3></td></tr>',
            $columns,
            count($games) === 1 ? 'this game' : 'these games'
        );

        foreach ($games as $game) {
            $html .= sprintf(
                '<tr><td colspan="%d" class="text-center">%s</td></tr>',
                $columns,
                $this->renderGame($game, $onlineId)
            );
        }

        return $html;
    }

    private function renderGame(PlayerCheatGame $game, string $onlineId): string
    {
        if ($game->gameId === null) {
            return Html::escape($game->gameName);
        }

        $path = PlayerUrlBuilder::gamePlayerPath(
            $game->gameId . '-' . $this->utility->slugify($game->gameName),
            $onlineId
        );

        return sprintf(
            '<a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover" href="%s">%s</a>',
            Html::escape($path),
            Html::escape($game->gameName)
        );
    }
}
