<?php

declare(strict_types=1);

use PSN100\TrophyRepository;
use PSN100\TrophyType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyRepositoryMysqlTest extends TestCase
{
    private const string NP_COMMUNICATION_ID = 'NPWR00001_00';

    private const string ACCOUNT_ID = '18446744073709551615';

    public function testTheAddressStartsWithTheIdOfTheTrophy(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        $id = $fixture->trophyId(self::NP_COMMUNICATION_ID, 1);
        $repository = new TrophyRepository($fixture->database);

        foreach (["{$id}", "{$id}-any-name"] as $segment) {
            $trophy = $repository->findBySegment($segment);

            $this->assertSame([$id, 'gold 1', TrophyType::Gold], [$trophy?->id, $trophy?->name, $trophy?->type]);
            $this->assertSame([self::NP_COMMUNICATION_ID, 'PS5'], [$trophy->game->name, $trophy->game->platform]);
        }

        foreach (['0', (string) ($id + 1), 'name', "-{$id}", '99999999999999999999'] as $segment) {
            $this->assertSame(null, $repository->findBySegment($segment));
        }
    }

    public function testAPlayerIsFoundWithTheTrophy(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        $fixture->addPlayer(self::ACCOUNT_ID);
        $fixture->earn(self::NP_COMMUNICATION_ID, self::ACCOUNT_ID, [0 => '2026-01-01 02:03:04']);
        $repository = new TrophyRepository($fixture->database);
        $onlineId = (string) $fixture->fetchValue('SELECT online_id FROM player');

        foreach ([[true, '2026-01-01 02:03:04'], [false, null]] as $orderId => $expected) {
            $trophy = $repository->findBySegment((string) $fixture->trophyId(self::NP_COMMUNICATION_ID, $orderId));
            $player = $repository->findPlayer($trophy, strtoupper($onlineId));

            $this->assertSame([self::ACCOUNT_ID, $onlineId], [$player?->accountId, $player?->onlineId]);
            $this->assertSame($expected, [$player?->trophy->isEarned, $player?->trophy->earnedDate]);
            $this->assertTrue($player?->trophy->trophy === $trophy);
        }
    }

    public function testAPlayerWithAPrivateProfileIsNotFound(): void
    {
        $fixture = self::createFixture();
        if ($fixture === null) {
            return;
        }

        $fixture->execute(
            "INSERT INTO player (account_id, online_id, status, private_since, country, plus, about_me) VALUES
                (2, 'Cheater', 1, NULL, 'se', 0, ''),
                (3, 'Private', 3, '2026-01-10', 'se', 0, ''),
                (4, 'PrivateCheater', 1, '2026-01-10', 'se', 0, '')"
        );
        $repository = new TrophyRepository($fixture->database);
        $trophy = $repository->findBySegment((string) $fixture->trophyId(self::NP_COMMUNICATION_ID, 0));

        $this->assertSame('2', $repository->findPlayer($trophy, 'Cheater')?->accountId);
        foreach (['Private', 'PrivateCheater', 'Nobody'] as $onlineId) {
            $this->assertSame(null, $repository->findPlayer($trophy, $onlineId));
        }
    }

    private static function createFixture(): ?MysqlTrophyFixture
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        $fixture = new MysqlTrophyFixture($database);
        $fixture->addTitle(self::NP_COMMUNICATION_ID, ['default' => ['bronze', 'gold']]);

        return $fixture;
    }
}
