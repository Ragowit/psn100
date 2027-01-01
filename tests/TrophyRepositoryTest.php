<?php

declare(strict_types=1);

use PSN100\TrophyRepository;
use PSN100\TrophyType;

require_once __DIR__ . '/MysqlTestCase.php';

final class TrophyRepositoryTest extends MysqlTestCase
{
    private const string NP_COMMUNICATION_ID = 'NPWR00001_00';

    private const string ACCOUNT_ID = '18446744073709551615';

    private TrophyRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::NP_COMMUNICATION_ID, ['default' => ['bronze', 'gold']]);
        $this->repository = new TrophyRepository($this->database);
    }

    public function testTheAddressStartsWithTheIdOfTheTrophy(): void
    {
        $id = $this->fixture->trophyId(self::NP_COMMUNICATION_ID, 1);

        foreach (["{$id}", "{$id}-any-name"] as $segment) {
            $trophy = $this->repository->findBySegment($segment);

            $this->assertSame([$id, 'gold 1', TrophyType::Gold], [$trophy?->id, $trophy?->name, $trophy?->type]);
            $this->assertSame([self::NP_COMMUNICATION_ID, 'PS5'], [$trophy->game->name, $trophy->game->platform]);
        }

        foreach (['0', (string) ($id + 1), 'name', "-{$id}", '99999999999999999999'] as $segment) {
            $this->assertSame(null, $this->repository->findBySegment($segment));
        }
    }

    public function testAPlayerIsFoundWithTheTrophy(): void
    {
        $this->fixture->addPlayer(self::ACCOUNT_ID);
        $this->fixture->earn(self::NP_COMMUNICATION_ID, self::ACCOUNT_ID, [0 => '2026-01-01 02:03:04']);
        $onlineId = (string) $this->fixture->fetchValue('SELECT online_id FROM player');

        foreach ([[true, '2026-01-01 02:03:04'], [false, null]] as $orderId => $expected) {
            $trophy = $this->repository->findBySegment((string) $this->fixture->trophyId(self::NP_COMMUNICATION_ID, $orderId));
            $player = $this->repository->findPlayer($trophy, strtoupper($onlineId));

            $this->assertSame([self::ACCOUNT_ID, $onlineId], [$player?->accountId, $player?->onlineId]);
            $this->assertSame($expected, [$player?->trophy->isEarned, $player?->trophy->earnedDate]);
            $this->assertTrue($player?->trophy->trophy === $trophy);
        }
    }

    public function testAPlayerWithAPrivateProfileIsNotFound(): void
    {
        $this->fixture->addPlayer('2', ['online_id' => 'Cheater', 'status' => 1]);
        $this->fixture->addPlayer('3', ['online_id' => 'Private', 'status' => 3, 'private_since' => '2026-01-10']);
        $this->fixture->addPlayer(
            '4',
            ['online_id' => 'PrivateCheater', 'status' => 1, 'private_since' => '2026-01-10']
        );
        $trophy = $this->repository->findBySegment((string) $this->fixture->trophyId(self::NP_COMMUNICATION_ID, 0));

        $this->assertSame('2', $this->repository->findPlayer($trophy, 'Cheater')?->accountId);
        foreach (['Private', 'PrivateCheater', 'Nobody'] as $onlineId) {
            $this->assertSame(null, $this->repository->findPlayer($trophy, $onlineId));
        }
    }
}
