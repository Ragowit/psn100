<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\ObsoleteGames;
use PSN100\TrophyCalculator;
use PSN100\TrophyMetaStatus;

/**
 * Gives a version what has been decided about its merged game, for when it becomes a game of its own. What the version
 * had before it was merged is no longer there, or can be years old.
 */
final readonly class DecisionCopier
{
    private ObsoleteGames $obsoleteGames;

    private TrophyCalculator $calculator;

    public function __construct(private PDO $database)
    {
        $this->obsoleteGames = new ObsoleteGames($database);
        $this->calculator = new TrophyCalculator($database);
    }

    /**
     * Has to be done while the child is still connected to the parent.
     */
    public function copy(string $child, string $parent): void
    {
        $this->copyUnobtainableTrophies($child);
        $this->obsoleteGames->copyStatus($parent, $child);
        $this->copyMessage($child, $parent);
        $this->copyIgdbLink($child, $parent);
        $this->copyIgdbRejections($child, $parent);
    }

    private function copyUnobtainableTrophies(string $child): void
    {
        $query = $this->database->prepare(
            'SELECT child.id
            FROM trophy_merge tm
            JOIN trophy parent
                ON parent.np_communication_id = tm.parent_np_communication_id
                AND parent.order_id = tm.parent_order_id
            JOIN trophy_meta parent_meta ON parent_meta.trophy_id = parent.id AND parent_meta.status = :unobtainable
            JOIN trophy child
                ON child.np_communication_id = tm.child_np_communication_id
                AND child.order_id = tm.child_order_id
            JOIN trophy_meta child_meta ON child_meta.trophy_id = child.id AND child_meta.status <> :unobtainable
            WHERE tm.child_np_communication_id = :child'
        );
        $query->bindValue(':unobtainable', TrophyMetaStatus::Unobtainable->value, PDO::PARAM_INT);
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->execute();
        $trophyIds = array_values(array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN)));

        if ($trophyIds === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare("UPDATE trophy_meta SET status = ? WHERE trophy_id IN ({$placeholders})");
        $query->execute([TrophyMetaStatus::Unobtainable->value, ...$trophyIds]);
        $this->calculator->recalculateChangedTrophies($child, $trophyIds);
    }

    private function copyMessage(string $child, string $parent): void
    {
        $this->execute(
            "UPDATE trophy_title_meta child
            JOIN trophy_title_meta parent ON parent.np_communication_id = :parent
            SET child.message = parent.message
            WHERE child.np_communication_id = :child AND child.message = ''",
            $child,
            $parent
        );
    }

    private function copyIgdbLink(string $child, string $parent): void
    {
        $this->execute(
            'INSERT INTO igdb_link (np_communication_id, igdb_game_id, source, linked_at, missing_at)
            SELECT :child, igdb_game_id, source, linked_at, missing_at
            FROM igdb_link
            WHERE np_communication_id = :parent
                AND NOT EXISTS (SELECT 1 FROM igdb_link own WHERE own.np_communication_id = :child)',
            $child,
            $parent
        );
    }

    private function copyIgdbRejections(string $child, string $parent): void
    {
        $this->execute(
            'INSERT INTO igdb_rejection (np_communication_id, igdb_game_id, rejected_at)
            SELECT :child, igdb_game_id, rejected_at
            FROM igdb_rejection parent
            WHERE np_communication_id = :parent
                AND NOT EXISTS (
                    SELECT 1
                    FROM igdb_rejection own
                    WHERE own.np_communication_id = :child AND own.igdb_game_id = parent.igdb_game_id
                )',
            $child,
            $parent
        );
    }

    private function execute(string $sql, string $child, string $parent): void
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':child', $child, PDO::PARAM_STR);
        $query->bindValue(':parent', $parent, PDO::PARAM_STR);
        $query->execute();
    }
}
