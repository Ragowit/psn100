<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Saves how a title, its groups and its trophies look right now, for the history page of the game.
 */
final readonly class TrophyHistoryRecorder
{
    private ChangelogWriter $changelog;

    public function __construct(private PDO $database)
    {
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * Belongs in the transaction that changes the title, or a change can be saved without its history.
     *
     * @return int The id of the new row in trophy_title_history.
     */
    public function recordByTitleId(int $titleId): int
    {
        $this->insert(
            'INSERT INTO trophy_title_history (trophy_title_id, detail, icon_url, set_version)
            SELECT id, detail, icon_url, set_version
            FROM trophy_title
            WHERE id = :id',
            $titleId
        );
        $historyId = (int) $this->database->lastInsertId();

        $this->insert(
            'INSERT INTO trophy_group_history (title_history_id, group_id, name, detail, icon_url)
            SELECT tth.id, tg.group_id, tg.name, tg.detail, tg.icon_url
            FROM trophy_title_history tth
            JOIN trophy_title tt ON tt.id = tth.trophy_title_id
            JOIN trophy_group tg ON tg.np_communication_id = tt.np_communication_id
            WHERE tth.id = :id',
            $historyId
        );
        $this->insert(
            'INSERT INTO trophy_history (
                title_history_id, group_id, order_id, name, detail, icon_url, progress_target_value
            )
            SELECT tth.id, t.group_id, t.order_id, t.name, t.detail, t.icon_url, t.progress_target_value
            FROM trophy_title_history tth
            JOIN trophy_title tt ON tt.id = tth.trophy_title_id
            JOIN trophy t ON t.np_communication_id = tt.np_communication_id
            WHERE tth.id = :id',
            $historyId
        );
        $this->changelog->add(ChangelogEntryType::GAME_HISTORY_SNAPSHOT, $titleId);

        return $historyId;
    }

    private function insert(string $sql, int $id): void
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':id', $id, PDO::PARAM_INT);
        $query->execute();
    }
}
