<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;
use PSN100\GameRepository;
use PSN100\RouteName;
use PSN100\Routing\GameRouteHandler;

require_once __DIR__ . '/TestCase.php';

final class GameRouteHandlerTest extends TestCase
{
    private GameDetails $game;

    private GamePlayer $player;

    private GameRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        $this->game = new GameDetails(123, 'Example', 'NPWR00001_00');
        $this->player = new GamePlayer('7', 'Player42');
        $this->repository = new class ($this->game, $this->player) extends GameRepository {
            public function __construct(private readonly GameDetails $game, private readonly GamePlayer $player)
            {
            }

            #[\Override]
            public function findBySegment(string $segment): ?GameDetails
            {
                return (int) $segment === $this->game->id ? $this->game : null;
            }

            #[\Override]
            public function findPlayer(GameDetails $game, string $onlineId): ?GamePlayer
            {
                return strcasecmp($onlineId, $this->player->onlineId) === 0 ? $this->player : null;
            }
        };
    }

    public function testThePageGetsTheGameAndThePlayer(): void
    {
        $cases = [
            [['123-example'], null],
            [['123-another-name', ''], null],
            [['123-example', 'player42'], $this->player],
            [['123-example', '<script>alert(1)</script>'], null],
        ];

        foreach ($cases as [$segments, $player]) {
            $result = $this->createHandler(RouteName::GameHistory)->handle($segments);

            $this->assertSame('game_history.php', $result->getInclude());
            $this->assertSame(
                ['route' => RouteName::GameHistory, 'game' => $this->game, 'gamePlayer' => $player],
                $result->getVariables()
            );
        }
    }

    public function testAPlayerWhoIsNotFoundLeadsToTheSamePageWithoutThePlayer(): void
    {
        $result = $this->createHandler(RouteName::GameHistory)->handle(['123', 'Nobody']);

        $this->assertTrue($result->shouldRedirect());
        $this->assertSame('/game-history/123-example', $result->getRedirect());
    }

    public function testAnUnknownGameIsNotFound(): void
    {
        $result = $this->createHandler(RouteName::Game)->handle(['124-example', 'player42']);

        $this->assertTrue($result->isNotFound());
        $this->assertSame(404, $result->getStatusCode());
    }

    public function testWithoutAGameTheListOfGamesIsShown(): void
    {
        foreach ([[], ['']] as $segments) {
            $this->assertSame('games.php', $this->createHandler(RouteName::Game, 'games.php')->handle($segments)->getInclude());
            $this->assertSame('/game/', $this->createHandler(RouteName::GameHistory)->handle($segments)->getRedirect());
        }
    }

    private function createHandler(RouteName $route, ?string $listTemplate = null): GameRouteHandler
    {
        return new GameRouteHandler($this->repository, $route, 'game_history.php', $listTemplate);
    }
}
