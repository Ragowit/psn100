<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\PlayerTrophy;
use PSN100\Routing\TrophyRouteHandler;
use PSN100\Trophy;
use PSN100\TrophyPlayer;
use PSN100\TrophyRepository;
use PSN100\TrophyType;

require_once __DIR__ . '/TestCase.php';

final class TrophyRouteHandlerTest extends TestCase
{
    private Trophy $trophy;

    private TrophyPlayer $player;

    private TrophyRouteHandler $handler;

    #[\Override]
    protected function setUp(): void
    {
        $this->trophy = new Trophy(new Game(1, 'Game'), 42, TrophyType::Gold, 'Example Trophy');
        $this->player = new TrophyPlayer('7', 'Player42', new PlayerTrophy($this->trophy));
        $this->handler = new TrophyRouteHandler(new class ($this->trophy, $this->player) extends TrophyRepository {
            public function __construct(private readonly Trophy $trophy, private readonly TrophyPlayer $player)
            {
            }

            #[\Override]
            public function findBySegment(string $segment): ?Trophy
            {
                return (int) $segment === $this->trophy->id ? $this->trophy : null;
            }

            #[\Override]
            public function findPlayer(Trophy $trophy, string $onlineId): ?TrophyPlayer
            {
                return strcasecmp($onlineId, $this->player->onlineId) === 0 ? $this->player : null;
            }
        });
    }

    public function testThePageGetsTheTrophyAndThePlayer(): void
    {
        $cases = [
            [['42-example-trophy'], null],
            [['42', 'player42'], $this->player],
            [['42-example-trophy', '<script>alert(1)</script>'], null],
        ];

        foreach ($cases as [$segments, $player]) {
            $result = $this->handler->handle($segments);

            $this->assertSame('trophy.php', $result->getInclude());
            $this->assertSame(['trophy' => $this->trophy, 'trophyPlayer' => $player], $result->getVariables());
        }
    }

    public function testAPlayerWhoIsNotFoundLeadsToTheTrophyWithoutThePlayer(): void
    {
        $result = $this->handler->handle(['42', 'Nobody']);

        $this->assertTrue($result->shouldRedirect());
        $this->assertSame('/trophy/42-example-trophy', $result->getRedirect());
    }

    public function testAnUnknownTrophyIsNotFound(): void
    {
        $result = $this->handler->handle(['43-example-trophy', 'player42']);

        $this->assertTrue($result->isNotFound());
        $this->assertSame(404, $result->getStatusCode());
    }

    public function testWithoutATrophyTheListOfTrophiesIsShown(): void
    {
        $this->assertSame('trophies.php', $this->handler->handle([])->getInclude());
        $this->assertSame('trophies.php', $this->handler->handle([''])->getInclude());
    }
}
