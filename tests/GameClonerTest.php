<?php

declare(strict_types=1);

use PSN100\Merge\GameCloner;
use PSN100\TrophyHistoryRecorder;

require_once __DIR__ . '/MergeTestCase.php';

final class GameClonerTest extends MergeTestCase
{
    private GameCloner $cloner;

    private int $gameId;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::PS5, ['default' => ['platinum', 'gold'], '001' => ['bronze']]);
        $this->gameId = $this->gameId(self::PS5);
        $this->cloner = new GameCloner($this->database);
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
            SET owners = 1, difficulty = 2, message = 'A message.', status = 1, recent_players = 3,
                owners_completed = 4, parent_np_communication_id = 'MERGE_000001', region = 'JP', rarity_points = 5,
                in_game_rarity_points = 6, psnprofiles_id = '7', obsolete_ids = '8'"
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
            "UPDATE trophy_meta
            SET status = 1, owners = 7, rarity_percent = 10.5, rarity_point = 6, rarity_name = 'RARE',
                in_game_rarity_percent = 20.5, in_game_rarity_point = 3, in_game_rarity_name = 'UNCOMMON'"
        );
        new TrophyHistoryRecorder($this->database)->recordByTitleId($this->gameId);
        $this->database->exec("UPDATE trophy_title_history SET discovered_at = '2026-01-01 00:00:00'");
        $this->database->exec('DELETE FROM psn100_change');

        $cloneId = $this->cloner->clone($this->gameId);

        $np = sprintf('MERGE_%06d', $cloneId);
        $this->assertSame(
            [[
                $cloneId, 'Example Game', 'A game.', 'title.png', 'PS4', 1, 2, 3, 4, '01.00',
                1, '2.00', 'A message.', 1, '8', 3, 4, 5, 6,
                // These say something about the version only.
                null, null, null,
            ]],
            $this->rows(
                'SELECT tt.id, tt.name, tt.detail, tt.icon_url, tt.platform, tt.bronze, tt.silver, tt.gold,
                    tt.platinum, tt.set_version, ttm.owners, ttm.difficulty, ttm.message, ttm.status,
                    ttm.obsolete_ids, ttm.recent_players, ttm.owners_completed, ttm.rarity_points,
                    ttm.in_game_rarity_points, ttm.parent_np_communication_id, ttm.region, ttm.psnprofiles_id
                FROM trophy_title tt JOIN trophy_title_meta ttm USING (np_communication_id)
                WHERE np_communication_id = ?',
                $np
            )
        );
        $this->assertSameRows(
            'SELECT group_id, name, detail, icon_url, bronze, silver, gold, platinum
            FROM trophy_group WHERE np_communication_id = ? ORDER BY group_id',
            2,
            self::PS5,
            $np
        );
        $this->assertSameRows(
            'SELECT t.group_id, t.order_id, t.hidden, t.type, t.name, t.detail, t.icon_url,
                t.progress_target_value, t.reward_name, t.reward_image_url, tm.status, tm.owners, tm.rarity_percent,
                tm.rarity_point, tm.rarity_name, tm.in_game_rarity_percent, tm.in_game_rarity_point,
                tm.in_game_rarity_name
            FROM trophy t JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE t.np_communication_id = ? ORDER BY t.order_id',
            3,
            self::PS5,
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
            $this->gameId,
            $cloneId
        );
        $this->assertSame([['GAME_CLONE', $this->gameId, $cloneId]], $this->changelog());
    }

    public function testACloneIsNamedAfterItsIdWhateverOthersAreAdding(): void
    {
        $other = MysqlTestDatabase::openSecondConnection();
        $other->beginTransaction();
        // MySQL would lock more than the row if another test had just deleted a game with the same id.
        new MysqlTrophyFixture($other)->addTitle('NPWR99999_00', []);
        $lastId = (int) $other->query('SELECT MAX(id) FROM trophy_title')->fetchColumn();

        $first = $this->cloner->clone($this->gameId);
        $other->rollBack();
        $second = $this->cloner->clone($this->gameId);

        $this->assertSame([$lastId + 1, $lastId + 2], [$first, $second]);
        $this->assertSame(
            [[$first, sprintf('MERGE_%06d', $first)], [$second, sprintf('MERGE_%06d', $second)]],
            $this->rows("SELECT id, np_communication_id FROM trophy_title WHERE np_communication_id LIKE 'MERGE%'")
        );
    }

    public function testAMissingRowForTheOwnersIsAdded(): void
    {
        $this->database->exec('DELETE FROM trophy_title_meta');

        $cloneId = $this->cloner->clone($this->gameId);

        $this->assertSame(
            [[sprintf('MERGE_%06d', $cloneId), 0, 0, '']],
            $this->rows('SELECT np_communication_id, owners, status, message FROM trophy_title_meta')
        );
    }

    public function testOnlyGamesThatAreNotMergedCanBeCloned(): void
    {
        $cloneId = $this->cloner->clone($this->gameId);

        $this->assertRefused("Can't clone an already cloned game.", fn () => $this->cloner->clone($cloneId));
        $this->assertRefused('There is no game with id 999999.', fn () => $this->cloner->clone(999999));

        $this->change('trophy_title_meta', ['status' => 2], ['np_communication_id' => self::PS5]);
        $this->assertRefused(
            'The game is already merged into another one.',
            fn () => $this->cloner->clone($this->gameId)
        );
        $this->assertCount(1, $this->changelog());
    }

    public function testAGameThatSomebodyIsSavingIsClonedAfterwards(): void
    {
        $save = static fn (PDO $other) => $other->exec("UPDATE trophy SET name = 'Unsaved'");
        $cloner = new GameCloner($this->database, $this->standInTheWay($save));

        $cloneId = $cloner->clone($this->gameId);

        $this->assertSame(
            $this->trophies(self::PS5),
            $this->trophies(sprintf('MERGE_%06d', $cloneId))
        );
        $this->assertCount(1, $this->changelog());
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
