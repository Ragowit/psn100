<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PDO;
use PSN100\TrophyRarityName;

/**
 * Saves what is new or different in a title. The caller has begun a transaction, and knows that the catalog still has
 * what the update was compared with.
 */
final readonly class CatalogWriter
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @return int the id of the new title
     */
    public function insertTitle(CatalogUpdate $update): int
    {
        return $this->insertRow(
            'trophy_title',
            ['np_communication_id' => $update->stored->npCommunicationId, ...$update->title]
        );
    }

    public function updateTitle(CatalogUpdate $update): void
    {
        $this->updateRow(
            'trophy_title',
            ['np_communication_id' => $update->stored->npCommunicationId],
            $update->title
        );
    }

    /**
     * Adds the row for the title's owners and rarity.
     */
    public function insertTitleMeta(string $npCommunicationId): void
    {
        $this->insertRow('trophy_title_meta', ['np_communication_id' => $npCommunicationId, 'message' => '']);
    }

    public function saveGroups(CatalogUpdate $update): void
    {
        foreach ($update->groups as $groupId => $changes) {
            $key = ['np_communication_id' => $update->stored->npCommunicationId, 'group_id' => (string) $groupId];

            if (isset($update->stored->groups[$groupId])) {
                $this->updateRow('trophy_group', $key, $changes);
            } else {
                $this->insertRow('trophy_group', [...$key, ...$changes]);
            }
        }
    }

    /**
     * Also adds the rows for owners and rarity to the trophies that lack them.
     */
    public function saveTrophies(CatalogUpdate $update): void
    {
        $trophyIdsWithoutMeta = [];

        foreach ($update->stored->trophies as $trophy) {
            if ($trophy['meta_id'] === null) {
                $trophyIdsWithoutMeta[] = (int) $trophy['id'];
            }
        }

        foreach ($update->trophies as $orderId => $changes) {
            $key = ['np_communication_id' => $update->stored->npCommunicationId, 'order_id' => $orderId];

            if ($update->isNewTrophy($orderId)) {
                $trophyIdsWithoutMeta[] = $this->insertRow('trophy', [...$key, ...$changes]);
            } else {
                $this->updateRow('trophy', $key, $changes);
            }
        }

        foreach ($trophyIdsWithoutMeta as $trophyId) {
            $this->insertRow('trophy_meta', ['trophy_id' => $trophyId, 'rarity_name' => TrophyRarityName::None->value]);
        }
    }

    /**
     * @param array<string, int|string|null> $row
     * @return int The id that the row got, in a table that numbers its rows.
     */
    private function insertRow(string $table, array $row): int
    {
        $query = $this->database->prepare("INSERT INTO {$table} SET " . self::assignments($row, ', '));
        $query->execute(array_values($row));

        return (int) $this->database->lastInsertId();
    }

    /**
     * @param array<string, int|string> $key
     * @param array<string, int|string|null> $changes
     */
    private function updateRow(string $table, array $key, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $query = $this->database->prepare(
            "UPDATE {$table} SET " . self::assignments($changes, ', ') . ' WHERE ' . self::assignments($key, ' AND ')
        );
        $query->execute([...array_values($changes), ...array_values($key)]);
    }

    /**
     * @param array<string, int|string|null> $row by column, whose names only come from this namespace
     */
    private static function assignments(array $row, string $separator): string
    {
        return implode($separator, array_map(
            static fn (string $column): string => $column . ' = ?',
            array_keys($row)
        ));
    }
}
