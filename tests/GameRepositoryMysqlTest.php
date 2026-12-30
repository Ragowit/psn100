<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameRepository;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class GameRepositoryMysqlTest extends TestCase
{
    public function testTheAddressStartsWithTheIdOfTheGame(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        $id = (int) $fixture->fetchValue('SELECT id FROM trophy_title');
        $fixture->execute(
            "UPDATE trophy_title_meta SET owners = 7, difficulty = 12.34, status = 3, message = 'Hello', region = 'EU'"
        );
        $repository = new GameRepository($fixture->database);

        foreach (["{$id}", "{$id}-any-name", "{$id}-"] as $segment) {
            $game = $repository->findBySegment($segment);

            $this->assertSame([$id, 'NPWR00001_00'], [$game?->id, $game?->npCommunicationId]);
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

        foreach (['0', (string) ($id + 1), 'name', '-', "-{$id}", '99999999999999999999'] as $segment) {
            $this->assertSame(null, $repository->findBySegment($segment));
        }
    }

    public function testAPlayerIsFoundWithTheProgressInTheGame(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        self::addPlayers($fixture);
        $fixture->execute(
            "INSERT INTO trophy_title_player VALUES
                ('NPWR00001_00', 18446744073709551615, 4, 3, 2, 1, 56, '2026-01-01', NULL, NULL),
                ('NPWR00002_00', 2, 4, 3, 2, 1, 56, '2026-01-01', NULL, NULL)"
        );
        $repository = new GameRepository($fixture->database);
        $game = $repository->findBySegment((string) $fixture->fetchValue('SELECT id FROM trophy_title'));

        $player = $repository->findPlayer($game, 'open');
        $this->assertSame(['18446744073709551615', 'Open'], [$player?->accountId, $player?->onlineId]);
        $this->assertSame([4, 3, 2, 1], array_values((array) $player?->progress?->trophies));
        $this->assertSame(56, $player?->progress?->percent);

        $player = $repository->findPlayer($game, 'Cheater');
        $this->assertSame(['2', null], [$player?->accountId, $player?->progress], 'Has only played another game.');
    }

    public function testAPlayerWithAPrivateProfileIsNotFound(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        self::addPlayers($fixture);
        $repository = new GameRepository($fixture->database);
        $game = $repository->findBySegment((string) $fixture->fetchValue('SELECT id FROM trophy_title'));

        foreach (['Private', 'PrivateCheater', 'Nobody'] as $onlineId) {
            $this->assertSame(null, $repository->findPlayer($game, $onlineId));
        }
    }

    private static function createFixture(): ?MysqlTrophyFixture
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        $fixture = new MysqlTrophyFixture($database);
        $fixture->addTitle('NPWR00001_00', []);

        return $fixture;
    }

    private static function addPlayers(MysqlTrophyFixture $fixture): void
    {
        $fixture->execute(
            "INSERT INTO player (account_id, online_id, status, private_since, country, plus, about_me) VALUES
                (18446744073709551615, 'Open', 0, NULL, 'se', 0, ''),
                (2, 'Cheater', 1, NULL, 'se', 0, ''),
                (3, 'Private', 3, '2026-01-10', 'se', 0, ''),
                (4, 'PrivateCheater', 1, '2026-01-10', 'se', 0, '')"
        );
    }
}
