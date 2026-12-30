<?php

declare(strict_types=1);

use PSN100\NestedDatabaseTransactionRunner;
use PSN100\TrophyHistoryRecorder;
use PSN100\TrophyTitleCloneService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyTitleCloneServiceTest extends MysqlTestCase
{
    private const string NP = 'NPWR10000_00';

    private MysqlTrophyFixture $fixture;

    private TrophyTitleCloneService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->fixture->addTitle(self::NP, ['default' => ['platinum', 'gold'], '001' => ['bronze']]);
        $this->service = new TrophyTitleCloneService(
            $this->database,
            new NestedDatabaseTransactionRunner($this->database)
        );
    }

    public function testACloneHasEverythingThatTheGameHas(): void
    {
        $this->database->exec(
            "UPDATE trophy_title
            SET name = 'Example Game', detail = 'A game.', icon_url = 'title.png', platform = 'PS4', bronze = 1,
                silver = 2, gold = 3, platinum = 4"
        );
        $this->database->exec(
            "UPDATE trophy_title_meta
            SET owners = 1, difficulty = 2, message = 'A message.', status = 2, recent_players = 3,
                owners_completed = 4, parent_np_communication_id = 'MERGE_000001', region = 'JP', rarity_points = 5"
        );
        $this->database->exec(
            "UPDATE trophy_group
            SET detail = 'A group.', icon_url = 'group.png', bronze = 1, silver = 2, gold = 3, platinum = 4"
        );
        $this->database->exec(
            "UPDATE trophy
            SET hidden = 1, detail = 'Do it.', icon_url = 'trophy.png', progress_target_value = 5,
                reward_name = 'Avatar', reward_image_url = 'reward.png'"
        );
        $this->database->exec(
            "UPDATE trophy_meta SET rarity_percent = 10.5, rarity_point = 6, status = 1, owners = 7, rarity_name = 'RARE'"
        );
        new TrophyHistoryRecorder($this->database)->recordByTitleId($this->gameId());
        $this->database->exec("UPDATE trophy_title_history SET discovered_at = '2026-01-01 00:00:00'");
        $this->database->exec('DELETE FROM psn100_change');

        $clone = $this->service->cloneFromGameId($this->gameId());

        $np = $clone['clone_np_communication_id'];
        $this->assertSame(sprintf('MERGE_%06d', $clone['clone_game_id']), $np);
        $this->assertSame(
            [[
                $clone['clone_game_id'], 'Example Game', 'A game.', 'title.png', 'PS4', 1, 2, 3, 4, '01.00',
                1, '2.00', 'A message.', 0, 3, 4, null, '', 5,
            ]],
            $this->rows(
                'SELECT tt.id, tt.name, tt.detail, tt.icon_url, tt.platform, tt.bronze, tt.silver, tt.gold,
                    tt.platinum, tt.set_version, ttm.owners, ttm.difficulty, ttm.message, ttm.status,
                    ttm.recent_players, ttm.owners_completed, ttm.parent_np_communication_id, ttm.region,
                    ttm.rarity_points
                FROM trophy_title tt JOIN trophy_title_meta ttm USING (np_communication_id)
                WHERE np_communication_id = ?',
                $np
            )
        );
        $this->assertSameRows(
            'SELECT group_id, name, detail, icon_url, bronze, silver, gold, platinum
            FROM trophy_group WHERE np_communication_id = ? ORDER BY group_id',
            2,
            self::NP,
            $np
        );
        $this->assertSameRows(
            'SELECT t.group_id, t.order_id, t.hidden, t.type, t.name, t.detail, t.icon_url,
                t.progress_target_value, t.reward_name, t.reward_image_url, tm.rarity_percent, tm.rarity_point,
                tm.status, tm.owners, tm.rarity_name
            FROM trophy t JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE t.np_communication_id = ? ORDER BY t.order_id',
            3,
            self::NP,
            $np
        );
        $this->assertSameRows(
            'SELECT tth.detail, tth.icon_url, tth.set_version, tth.discovered_at, tgh.group_id, tgh.name,
                tgh.detail AS group_detail, tgh.icon_url AS group_icon_url, th.order_id, th.name AS trophy_name,
                th.detail AS trophy_detail, th.icon_url AS trophy_icon_url, th.progress_target_value
            FROM trophy_title_history tth
            JOIN trophy_group_history tgh ON tgh.title_history_id = tth.id
            JOIN trophy_history th ON th.title_history_id = tth.id AND th.group_id = tgh.group_id
            WHERE tth.trophy_title_id = ? ORDER BY th.order_id',
            3,
            $this->gameId(),
            $clone['clone_game_id']
        );
        $this->assertSame(
            [['GAME_CLONE', $this->gameId(), $clone['clone_game_id']]],
            $this->rows('SELECT change_type, param_1, param_2 FROM psn100_change')
        );
    }

    public function testACloneIsNamedAfterItsIdWhateverOthersAreAdding(): void
    {
        $other = MysqlTestDatabase::openSecondConnection();
        $other->beginTransaction();
        new MysqlTrophyFixture($other)->addTitle('NPWR20000_00', []);
        $lastId = (int) $other->query('SELECT MAX(id) FROM trophy_title')->fetchColumn();

        $first = $this->service->cloneFromGameId($this->gameId());
        $other->rollBack();
        $second = $this->service->cloneFromGameId($this->gameId());

        $this->assertSame(
            [
                ['clone_game_id' => $lastId + 1, 'clone_np_communication_id' => sprintf('MERGE_%06d', $lastId + 1)],
                ['clone_game_id' => $lastId + 2, 'clone_np_communication_id' => sprintf('MERGE_%06d', $lastId + 2)],
            ],
            [$first, $second]
        );
    }

    public function testAMissingRowForTheOwnersIsAdded(): void
    {
        $this->database->exec('DELETE FROM trophy_title_meta');

        $clone = $this->service->cloneFromGameId($this->gameId());

        $this->assertSame(
            [[$clone['clone_np_communication_id'], 0, 0, '']],
            $this->rows('SELECT np_communication_id, owners, status, message FROM trophy_title_meta')
        );
    }

    public function testOnlyGamesFromSonyCanBeCloned(): void
    {
        $clone = $this->service->cloneFromGameId($this->gameId());
        $refusals = [$clone['clone_game_id'] => "Can't clone an already cloned game.", 999999 => 'Game not found.'];

        foreach ($refusals as $gameId => $message) {
            try {
                $this->service->cloneFromGameId($gameId);
                $this->fail('Expected a refusal: ' . $message);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }
    }

    private function gameId(): int
    {
        return (int) $this->fixture->fetchValue('SELECT MIN(id) FROM trophy_title');
    }

    private function assertSameRows(string $sql, int $count, int|string $ofGame, int|string $ofClone): void
    {
        $rows = $this->rows($sql, $ofGame);

        $this->assertCount($count, $rows);
        $this->assertSame($rows, $this->rows($sql, $ofClone));
    }

    /**
     * @return list<list<int|float|string|null>>
     */
    private function rows(string $sql, int|string ...$parameters): array
    {
        return $this->fixture->execute($sql, $parameters)->fetchAll(PDO::FETCH_NUM);
    }
}
