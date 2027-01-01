<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameRepository;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameRepositoryTest extends MysqlTestCase
{
    private int $gameId;

    private GameRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->gameId = $this->fixture->addGame('NPWR00001_00', [], [
            'owners' => 7,
            'difficulty' => 12.34,
            'status' => GameAvailabilityStatus::OBSOLETE->value,
            'message' => 'Hello',
            'region' => 'EU',
        ]);
        $this->repository = new GameRepository($this->database);
    }

    public function testTheAddressStartsWithTheIdOfTheGame(): void
    {
        foreach (["{$this->gameId}", "{$this->gameId}-any-name", "{$this->gameId}-"] as $segment) {
            $game = $this->repository->findBySegment($segment);

            $this->assertSame([$this->gameId, 'NPWR00001_00'], [$game?->id, $game?->npCommunicationId]);
        }

        $this->assertSame(
            [7, '12.34', GameAvailabilityStatus::OBSOLETE, 'Hello', 'EU', null],
            [
                $game->owners,
                $game->difficulty,
                $game->status,
                $game->message,
                $game->region,
                $game->parentNpCommunicationId,
            ]
        );

        $missing = (string) ($this->gameId + 1);
        foreach (['0', $missing, 'name', '-', "-{$this->gameId}", '99999999999999999999'] as $segment) {
            $this->assertSame(null, $this->repository->findBySegment($segment));
        }
    }

    public function testAPlayerIsFoundWithTheProgressInTheGame(): void
    {
        $this->addPlayers();
        $progress = ['bronze' => 4, 'silver' => 3, 'gold' => 2, 'platinum' => 1, 'progress' => 56];
        $this->fixture->addProgress('NPWR00001_00', '18446744073709551615', $progress);
        $this->fixture->addProgress('NPWR00002_00', '2', $progress);
        $game = $this->repository->findBySegment((string) $this->gameId);

        $player = $this->repository->findPlayer($game, 'open');
        $this->assertSame(['18446744073709551615', 'Open'], [$player?->accountId, $player?->onlineId]);
        $this->assertSame([4, 3, 2, 1], array_values((array) $player?->progress?->trophies));
        $this->assertSame(56, $player?->progress?->percent);

        $player = $this->repository->findPlayer($game, 'Cheater');
        $this->assertSame(['2', null], [$player?->accountId, $player?->progress], 'Has only played another game.');
    }

    public function testAPlayerWithAPrivateProfileIsNotFound(): void
    {
        $this->addPlayers();
        $game = $this->repository->findBySegment((string) $this->gameId);

        foreach (['Private', 'PrivateCheater', 'Nobody'] as $onlineId) {
            $this->assertSame(null, $this->repository->findPlayer($game, $onlineId));
        }
    }

    private function addPlayers(): void
    {
        $this->fixture->addPlayer('18446744073709551615', ['online_id' => 'Open']);
        $this->fixture->addPlayer('2', ['online_id' => 'Cheater', 'status' => 1]);
        $this->fixture->addPlayer('3', ['online_id' => 'Private', 'status' => 3, 'private_since' => '2026-01-10']);
        $this->fixture->addPlayer(
            '4',
            ['online_id' => 'PrivateCheater', 'status' => 1, 'private_since' => '2026-01-10']
        );
    }
}
