<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\GameRepository;
use PSN100\Player;
use PSN100\PlayerPage;
use PSN100\PlayerRepository;
use PSN100\Router;
use PSN100\Trophy;
use PSN100\TrophyRepository;
use PSN100\TrophyType;

final class RouterTest extends TestCase
{
    private Router $router;

    private GameRepository $gameRepository;

    private TrophyRepository $trophyRepository;

    private PlayerRepository $playerRepository;

    protected function setUp(): void
    {
        $this->gameRepository = new class extends GameRepository {
            /** @var list<string> */
            public array $receivedSegments = [];

            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            #[\Override]
            public function findBySegment(string $segment): ?GameDetails
            {
                $this->receivedSegments[] = $segment;

                return (int) $segment === 123 ? new GameDetails(123, 'Example', 'NPWR00001_00') : null;
            }
        };

        $this->trophyRepository = new class extends TrophyRepository {
            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            #[\Override]
            public function findBySegment(string $segment): ?Trophy
            {
                return (int) $segment === 55 ? new Trophy(new Game(1, 'Game'), 55, TrophyType::Gold, 'Trophy') : null;
            }
        };

        $this->playerRepository = new class extends PlayerRepository {
            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            #[\Override]
            public function findByOnlineId(string $onlineId): ?Player
            {
                return strtolower($onlineId) === 'some user' ? new Player(99, 'Some User') : null;
            }
        };

        $this->router = new Router($this->gameRepository, $this->trophyRepository, $this->playerRepository);
    }

    public function testDispatchReturnsHomePageForEmptyPath(): void
    {
        $result = $this->router->dispatch('/');

        $this->assertTrue($result->shouldInclude());
        $this->assertSame('home.php', $result->getInclude());
        $this->assertFalse($result->shouldRedirect());
        $this->assertFalse($result->isNotFound());
    }

    public function testDispatchRoutesToSimplePageWithoutExtraSegments(): void
    {
        $result = $this->router->dispatch('/about');

        $this->assertTrue($result->shouldInclude());
        $this->assertSame('about.php', $result->getInclude());
    }

    public function testDispatchRoutesToPrivacyPage(): void
    {
        $result = $this->router->dispatch('/privacy/');

        $this->assertTrue($result->shouldInclude());
        $this->assertSame('privacy.php', $result->getInclude());
    }

    public function testDispatchRedirectsSimplePageWhenExtraSegmentsPresent(): void
    {
        $result = $this->router->dispatch('/about/more');

        $this->assertTrue($result->shouldRedirect());
        $this->assertSame('/about/', $result->getRedirect());
        $this->assertFalse($result->shouldInclude());
    }

    public function testDispatchReturnsNotFoundForUnknownRoute(): void
    {
        $result = $this->router->dispatch('/unknown');

        $this->assertTrue($result->isNotFound());
        $this->assertSame(404, $result->getStatusCode());
        $this->assertFalse($result->shouldInclude());
        $this->assertFalse($result->shouldRedirect());
    }

    public function testDispatchRoutesToThePagesOfAGameAndATrophy(): void
    {
        $templates = [
            '/game' => 'games.php',
            '/game/123-example' => 'game.php',
            '/game-history/123-example' => 'game_history.php',
            '/game-igdb/123-example' => 'game_igdb.php',
            '/game-leaderboard/123-example' => 'game_players.php',
            '/game-recent-players/123-example' => 'game_players.php',
            '/trophy/' => 'trophies.php',
            '/trophy/55-trophy' => 'trophy.php',
        ];

        foreach ($templates as $path => $template) {
            $this->assertSame($template, $this->router->dispatch($path)->getInclude());
        }

        foreach (['/game-history', '/game-igdb/', '/game-leaderboard/', '/game-recent-players'] as $path) {
            $this->assertSame('/game/', $this->router->dispatch($path)->getRedirect());
        }
    }

    public function testDispatchKeepsTheSlugOfTheAddressEncoded(): void
    {
        $segment = '123-collar-%C3%97-malice-unlimited';

        // Some servers give the address decoded.
        foreach ([$segment, "123-collar-\u{00D7}-malice-unlimited"] as $requestedSegment) {
            $this->gameRepository->receivedSegments = [];
            $result = $this->router->dispatch('/game/' . $requestedSegment);

            $this->assertSame('game.php', $result->getInclude());
            $this->assertSame([$segment], $this->gameRepository->receivedSegments);
        }
    }

    public function testDispatchIgnoresAPlayerNameThatCannotExist(): void
    {
        $result = $this->router->dispatch('/game/123-example/%3Cscript%3Ealert(1)%3C/script%3E');

        $this->assertSame('game.php', $result->getInclude());
        $this->assertSame(null, $result->getVariables()['gamePlayer']);
    }

    public function testDispatchRoutesToThePagesOfAPlayer(): void
    {
        foreach (PlayerPage::cases() as $page) {
            $result = $this->router->dispatch($page->getPath('Some User'));

            $this->assertSame($page->getTemplate(), $result->getInclude());
            $this->assertSame($page, $result->getVariables()['playerPage']);
            $this->assertSame(99, $result->getVariables()['player']->accountId);
        }
    }

    public function testDispatchRedirectsAnUnknownPageToThePlayer(): void
    {
        $this->assertSame('/player/Some%20User', $this->router->dispatch('/player/some%20user/unknown')->getRedirect());
        $this->assertSame('/leaderboard/trophy', $this->router->dispatch('/player/')->getRedirect());
    }

    public function testDispatchReturnsNotFoundForUnknownPlayer(): void
    {
        $result = $this->router->dispatch('/player/Unknown');

        $this->assertTrue($result->isNotFound());
        $this->assertFalse($result->shouldRedirect());
    }

    public function testDispatchReturnsNotFoundForUnknownGameAndTrophy(): void
    {
        $this->assertTrue($this->router->dispatch('/game/999999-missing')->isNotFound());
        $this->assertTrue($this->router->dispatch('/game-history/999999')->isNotFound());
        $this->assertTrue($this->router->dispatch('/trophy/999999-missing')->isNotFound());
    }
}
