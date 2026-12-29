<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\GameHeaderService;
use PSN100\GamePage;
use PSN100\GameService;
use PSN100\TrophyProgress;

require_once __DIR__ . '/TestCase.php';

final class GamePageTest extends TestCase
{
    public function testTrophyGroupPlayerIsOnlyShownForPlayersOfTheGame(): void
    {
        $groupPlayers = ['default' => TrophyProgress::fromRow(['bronze' => 3, 'progress' => 42])];

        $page = $this->createPage(TrophyProgress::fromRow(['progress' => 21]), $groupPlayers, 'Player');
        $this->assertSame(42, $page->getTrophyGroupPlayer('default')?->percent);
        $this->assertSame(null, $page->getTrophyGroupPlayer('001'));

        $page = $this->createPage(null, $groupPlayers, 'Player');
        $this->assertSame(null, $page->getTrophyGroupPlayer('default'), 'A player who has not played the game.');

        $page = $this->createPage(null, $groupPlayers, null);
        $this->assertSame(null, $page->getTrophyGroupPlayer('default'), 'No player.');
    }

    /**
     * @param array<string, TrophyProgress> $groupPlayers
     */
    private function createPage(?TrophyProgress $gamePlayer, array $groupPlayers, ?string $onlineId): GamePage
    {
        $gameService = new readonly class ($gamePlayer, $groupPlayers) extends GameService {
            /**
             * @param array<string, TrophyProgress> $groupPlayers
             */
            public function __construct(private ?TrophyProgress $gamePlayer, private array $groupPlayers)
            {
            }

            #[\Override]
            public function getGame(int $gameId): GameDetails
            {
                return new GameDetails($gameId, 'Example Game', 'NPWR00001_00');
            }

            #[\Override]
            public function getPlayerAccountId(string $onlineId): string
            {
                return '7';
            }

            #[\Override]
            public function getGamePlayer(string $npCommunicationId, int|string $accountId): ?TrophyProgress
            {
                return $this->gamePlayer;
            }

            #[\Override]
            public function getTrophyGroupPlayers(string $npCommunicationId, int|string $accountId): array
            {
                return $this->groupPlayers;
            }
        };
        $headerService = new readonly class extends GameHeaderService {
            public function __construct()
            {
            }

            #[\Override]
            public function buildHeaderData(GameDetails $game): GameHeaderData
            {
                return new GameHeaderData();
            }
        };

        return new GamePage($gameService, $headerService, 1, [], $onlineId);
    }
}
