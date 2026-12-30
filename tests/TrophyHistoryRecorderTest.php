<?php

declare(strict_types=1);

use PSN100\TrophyHistoryRecorder;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyHistoryRecorderTest extends MysqlTestCase
{
    public function testKeepsHowTheTitleLooked(): void
    {
        $fixture = new MysqlTrophyFixture($this->database);
        $fixture->addTitle('NPWR10000_00', ['default' => ['gold'], '001' => ['bronze']]);
        $fixture->addTitle('NPWR20000_00', ['default' => ['gold']]);
        $this->database->exec(
            "UPDATE trophy_title SET detail = 'A game.', icon_url = 'title.png', set_version = '01.00'"
        );
        $this->database->exec("UPDATE trophy_group SET detail = 'A group.', icon_url = 'group.png'");
        $this->database->exec(
            "UPDATE trophy SET detail = 'Do it.', icon_url = 'trophy.png', progress_target_value = 5"
        );
        $titleId = (int) $fixture->fetchValue("SELECT id FROM trophy_title WHERE np_communication_id = 'NPWR10000_00'");
        $recorder = new TrophyHistoryRecorder($this->database);

        $firstId = $recorder->recordByTitleId($titleId);
        $this->database->exec("UPDATE trophy_title SET detail = 'A better game.'");
        $this->database->exec("UPDATE trophy_group SET detail = 'A better group.' WHERE group_id = '001'");
        $this->database->exec("UPDATE trophy SET detail = 'Do it twice.' WHERE group_id = '001'");
        $secondId = $recorder->recordByTitleId($titleId);

        $this->assertSame(
            [
                [$firstId, $titleId, 'A game.', 'title.png', '01.00'],
                [$secondId, $titleId, 'A better game.', 'title.png', '01.00'],
            ],
            $this->rows('SELECT id, trophy_title_id, detail, icon_url, set_version FROM trophy_title_history')
        );
        $names = $this->rows(
            "SELECT group_id, name FROM trophy_group WHERE np_communication_id = 'NPWR10000_00' ORDER BY group_id"
        );
        $this->assertSame(
            [
                [$firstId, ...$names[0], 'A group.', 'group.png'],
                [$firstId, ...$names[1], 'A group.', 'group.png'],
                [$secondId, ...$names[0], 'A better group.', 'group.png'],
                [$secondId, ...$names[1], 'A group.', 'group.png'],
            ],
            $this->rows(
                'SELECT title_history_id, group_id, name, detail, icon_url
                FROM trophy_group_history ORDER BY title_history_id, group_id'
            )
        );
        $this->assertSame(
            [
                [$firstId, 'default', 0, 'Do it.', 'trophy.png', 5],
                [$firstId, '001', 1, 'Do it.', 'trophy.png', 5],
                [$secondId, 'default', 0, 'Do it.', 'trophy.png', 5],
                [$secondId, '001', 1, 'Do it twice.', 'trophy.png', 5],
            ],
            $this->rows(
                'SELECT title_history_id, group_id, order_id, detail, icon_url, progress_target_value
                FROM trophy_history ORDER BY title_history_id, order_id'
            )
        );
        $this->assertSame(
            [['GAME_HISTORY_SNAPSHOT', $titleId], ['GAME_HISTORY_SNAPSHOT', $titleId]],
            $this->rows('SELECT change_type, param_1 FROM psn100_change ORDER BY id')
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function rows(string $sql): array
    {
        return $this->database->query($sql)->fetchAll(PDO::FETCH_NUM);
    }
}
