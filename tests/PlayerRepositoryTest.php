<?php

declare(strict_types=1);

use PSN100\PlayerRepository;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerRepositoryTest extends MysqlTestCase
{
    private const string ACCOUNT_ID = '18446744073709551615';

    private PlayerRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new PlayerRepository($this->database);
    }

    public function testAPlayerWhoIsNotHereYetIsAdded(): void
    {
        $this->repository->upsertFromPsnProfile(self::ACCOUNT_ID, 'Hunter', 'SE', 'avatar.png', true, 'I hunt. 🏆');

        $this->assertSame(
            [[self::ACCOUNT_ID, 'Hunter', 'se', 'avatar.png', 1, 'I hunt. 🏆', PlayerStatus::NEW_PLAYER->value]],
            $this->fetchPlayers()
        );
    }

    public function testTheProfileOfAPlayerIsReplacedAndNothingElse(): void
    {
        $fixture = new MysqlTrophyFixture($this->database);
        $fixture->addPlayer(self::ACCOUNT_ID);
        $fixture->addPlayer('8');
        $this->database->exec('UPDATE player SET bronze = 7, status = 4');

        $this->repository->upsertFromPsnProfile(self::ACCOUNT_ID, 'Collector', 'no', 'new.png', true, 'I collect.');

        $this->assertSame(
            [['8', 'p8', 'se', null, 0, '', 4], [self::ACCOUNT_ID, 'Collector', 'no', 'new.png', 1, 'I collect.', 4]],
            $this->fetchPlayers()
        );
        $this->assertSame([[7], [7]], $this->database->query('SELECT bronze FROM player')->fetchAll(PDO::FETCH_NUM));
    }

    public function testFindsAPlayerByTheNameInAnyCase(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, country, plus, about_me, status) VALUES
                (1882371903386905898, 'Hunter', 'se', 0, '', 0), (2, 'Hunter2', 'se', 0, '', 4);
            INSERT INTO player_ranking VALUES (1882371903386905898, 60, 6, 70, 7, 180, 8)"
        );
        $player = $this->repository->findByOnlineId('hUNTER');

        $this->assertSame([1882371903386905898, 'Hunter', 60], [$player?->accountId, $player?->onlineId, $player?->rank]);
        $this->assertSame(PlayerStatus::INACTIVE, $this->repository->findByOnlineId('Hunter2')?->status);
        $this->assertSame(null, $this->repository->findByOnlineId('Hunter3'));
        // The server decodes the address, so the name can be anything.
        $this->assertSame(null, $this->repository->findByOnlineId("\xff"));
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchPlayers(): array
    {
        return $this->database->query(
            'SELECT CAST(account_id AS CHAR), online_id, country, avatar_url, plus, about_me, status
            FROM player ORDER BY player.account_id'
        )->fetchAll(PDO::FETCH_NUM);
    }
}
