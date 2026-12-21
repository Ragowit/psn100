<?php

declare(strict_types=1);

use PSN100\GameRepository;
use PSN100\PlayerRepository;
use PSN100\Router;
use PSN100\TrophyRepository;

final class RouterTest extends TestCase
{
    private Router $router;

    private GameRepository $gameRepository;

    private TrophyRepository $trophyRepository;

    private PlayerRepository $playerRepository;

    protected function setUp(): void
    {
        $this->gameRepository = new class extends GameRepository {
            /** @var list<string|null> */
            public array $receivedSegments = [];

            /** @var array<string, int> */
            public array $idsBySegment = [];

            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            public function findIdFromSegment(?string $segment): ?int
            {
                $this->receivedSegments[] = $segment;

                if ($segment === null) {
                    return null;
                }

                return $this->idsBySegment[$segment] ?? null;
            }
        };

        $this->trophyRepository = new class extends TrophyRepository {
            /** @var list<string|null> */
            public array $receivedSegments = [];

            /** @var array<string, int> */
            public array $idsBySegment = [];

            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            public function findIdFromSegment(?string $segment): ?int
            {
                $this->receivedSegments[] = $segment;

                if ($segment === null) {
                    return null;
                }

                return $this->idsBySegment[$segment] ?? null;
            }
        };

        $this->playerRepository = new class extends PlayerRepository {
            public ?string $lastRequestedOnlineId = null;

            public ?int $lastRequestedAccountId = null;

            /** @var array<string, int> */
            public array $accountIdsByOnlineId = [];

            /** @var array<int, array> */
            public array $playersByAccountId = [];

            public function __construct()
            {
                // The parent constructor requires a PDO instance, which is not needed for the tests.
            }

            public function findAccountIdByOnlineId(string $onlineId): ?int
            {
                $this->lastRequestedOnlineId = $onlineId;

                return $this->accountIdsByOnlineId[$onlineId] ?? null;
            }

            public function fetchPlayerByAccountId(int $accountId): ?array
            {
                $this->lastRequestedAccountId = $accountId;

                return $this->playersByAccountId[$accountId] ?? null;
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

    public function testDispatchProvidesGameVariablesWhenRouteMatches(): void
    {
        $this->gameRepository->idsBySegment['123-example'] = 123;

        $result = $this->router->dispatch('/game/123-example/player42');

        $this->assertSame(['123-example'], array_filter($this->gameRepository->receivedSegments));
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('game.php', $result->getInclude());
        $this->assertSame(
            [
                'gameId' => 123,
                'player' => 'player42',
            ],
            $result->getVariables()
        );
    }

    public function testDispatchRoutesGameUrlsWithDecodedUnicodeSlug(): void
    {
        // Apache SCRIPT_URL often contains decoded UTF-8 (×) rather than %C3%97.
        // RequestUriPath re-encodes before parsing, so the handler sees the encoded segment.
        $encodedSegment = '1163-collar-%C3%97-malice-unlimited';
        $this->gameRepository->idsBySegment[$encodedSegment] = 1163;

        $result = $this->router->dispatch('/game/1163-collar-' . "\u{00D7}" . '-malice-unlimited');

        $this->assertSame([$encodedSegment], array_filter($this->gameRepository->receivedSegments));
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('game.php', $result->getInclude());
        $this->assertSame(
            [
                'gameId' => 1163,
                'player' => null,
            ],
            $result->getVariables()
        );
    }

    public function testDispatchRoutesGameUrlsWithPercentEncodedUnicodeSlug(): void
    {
        $segment = '1163-collar-%C3%97-malice-unlimited';
        $this->gameRepository->idsBySegment[$segment] = 1163;

        $result = $this->router->dispatch('/game/' . $segment);

        $this->assertSame([$segment], array_filter($this->gameRepository->receivedSegments));
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('game.php', $result->getInclude());
        $this->assertSame(
            [
                'gameId' => 1163,
                'player' => null,
            ],
            $result->getVariables()
        );
    }

    public function testDispatchIgnoresInvalidGamePlayerSegment(): void
    {
        $this->gameRepository->idsBySegment['123-example'] = 123;

        $result = $this->router->dispatch('/game/123-example/%3Cscript%3Ealert(1)%3C/script%3E');

        $this->assertTrue($result->shouldInclude());
        $this->assertSame('game.php', $result->getInclude());
        $this->assertSame(
            [
                'gameId' => 123,
                'player' => null,
            ],
            $result->getVariables()
        );
    }

    public function testDispatchProvidesHistoryVariablesWhenRouteMatches(): void
    {
        $this->gameRepository->idsBySegment['77-sample'] = 77;

        $result = $this->router->dispatch('/game-history/77-sample');

        $this->assertSame(['77-sample'], array_filter($this->gameRepository->receivedSegments));
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('game_history.php', $result->getInclude());
        $this->assertSame(
            [
                'gameId' => 77,
                'player' => null,
            ],
            $result->getVariables()
        );
    }

    public function testDispatchProvidesTrophyVariablesWhenRouteMatches(): void
    {
        $this->trophyRepository->idsBySegment['55-trophy'] = 55;

        $result = $this->router->dispatch('/trophy/55-trophy/some-player');

        $this->assertSame(['55-trophy'], array_filter($this->trophyRepository->receivedSegments));
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('trophy.php', $result->getInclude());
        $this->assertSame(
            [
                'trophyId' => 55,
                'player' => 'some-player',
            ],
            $result->getVariables()
        );
    }

    public function testDispatchProvidesPlayerVariablesForKnownPlayer(): void
    {
        $this->playerRepository->accountIdsByOnlineId['Some User'] = 99;
        $this->playerRepository->playersByAccountId[99] = ['account_id' => 99, 'name' => 'Some User'];

        $result = $this->router->dispatch('/player/Some%20User/log');

        $this->assertSame('Some User', $this->playerRepository->lastRequestedOnlineId);
        $this->assertSame(99, $this->playerRepository->lastRequestedAccountId);
        $this->assertTrue($result->shouldInclude());
        $this->assertSame('player_log.php', $result->getInclude());
        $this->assertSame(
            [
                'accountId' => 99,
                'player' => ['account_id' => 99, 'name' => 'Some User'],
                'onlineId' => 'Some User',
            ],
            $result->getVariables()
        );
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
