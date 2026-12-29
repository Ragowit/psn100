<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Game\GamePlayerProgress;
use PSN100\Game\GameTrophyGroupPlayer;
use PSN100\GameHeaderService;
use PSN100\GamePage;
use PSN100\GameService;
use PSN100\Utility;

require_once __DIR__ . '/TestCase.php';

final class GamePageTest extends TestCase
{
    public function testTrophyGroupPlayerIsOnlyShownForPlayersOfTheGame(): void
    {
        $groupPlayers = ['default' => GameTrophyGroupPlayer::fromArray(['bronze' => 3, 'progress' => 42])];

        $page = $this->createPage(GamePlayerProgress::fromArray(['progress' => 21]), $groupPlayers, 'Player');
        $this->assertSame(42, $page->getTrophyGroupPlayer('default')?->getProgress());
        $this->assertSame(null, $page->getTrophyGroupPlayer('001'));

        $page = $this->createPage(null, $groupPlayers, 'Player');
        $this->assertSame(null, $page->getTrophyGroupPlayer('default'), 'A player who has not played the game.');

        $page = $this->createPage(null, $groupPlayers, null);
        $this->assertSame(null, $page->getTrophyGroupPlayer('default'), 'No player.');
    }

    /**
     * @param array<string, GameTrophyGroupPlayer> $groupPlayers
     */
    private function createPage(?GamePlayerProgress $gamePlayer, array $groupPlayers, ?string $onlineId): GamePage
    {
        $gameService = new readonly class ($gamePlayer, $groupPlayers) extends GameService {
            /**
             * @param array<string, GameTrophyGroupPlayer> $groupPlayers
             */
            public function __construct(private ?GamePlayerProgress $gamePlayer, private array $groupPlayers)
            {
            }

            #[\Override]
            public function getGame(int $gameId): GameDetails
            {
                return GameDetails::fromArray(['id' => $gameId, 'np_communication_id' => 'NPWR00001_00']);
            }

            #[\Override]
            public function getPlayerAccountId(string $onlineId): string
            {
                return '7';
            }

            #[\Override]
            public function getGamePlayer(string $npCommunicationId, int|string $accountId): ?GamePlayerProgress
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
                return new GameHeaderData(null, [], 0, [], null);
            }
        };

        return new GamePage($gameService, $headerService, new Utility(), 1, [], $onlineId);
    }
}
