<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PDO;

/**
 * What the catalog has about a title: its own row, its groups and its trophies.
 */
final readonly class StoredTitle
{
    /**
     * @param array<string, int|string|null>|null $title null when the title is not in the catalog. The status is
     *     null when the row in trophy_title_meta is missing.
     * @param array<array-key, array<string, int|string|null>> $groups by group id
     * @param array<int, array<string, int|string|null>> $trophies by order id
     */
    public function __construct(
        public string $npCommunicationId,
        public ?array $title = null,
        public array $groups = [],
        public array $trophies = [],
    ) {
    }

    #[\NoDiscard]
    public static function load(PDO $database, string $npCommunicationId): self
    {
        return new self(
            $npCommunicationId,
            array_first(self::fetchRows(
                $database,
                $npCommunicationId,
                'SELECT tt.np_communication_id, tt.id, tt.name, tt.detail, tt.icon_url, tt.platform, tt.set_version,
                    ttm.status
                FROM trophy_title tt
                LEFT JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
                WHERE tt.np_communication_id = :np_communication_id'
            )),
            self::fetchRows(
                $database,
                $npCommunicationId,
                'SELECT group_id, name, detail, icon_url
                FROM trophy_group
                WHERE np_communication_id = :np_communication_id
                ORDER BY group_id'
            ),
            self::fetchRows(
                $database,
                $npCommunicationId,
                'SELECT t.order_id, t.id, t.group_id, t.hidden, t.type, t.name, t.detail, t.icon_url,
                    t.progress_target_value, t.reward_name, t.reward_image_url, tm.trophy_id AS meta_id
                FROM trophy t
                LEFT JOIN trophy_meta tm ON tm.trophy_id = t.id
                WHERE t.np_communication_id = :np_communication_id
                ORDER BY t.order_id'
            ),
        );
    }

    /**
     * Whether the title and all its trophies have their rows for owners and rarity.
     */
    public function hasAllMeta(): bool
    {
        return isset($this->title['status'])
            && array_all($this->trophies, static fn (array $trophy): bool => $trophy['meta_id'] !== null);
    }

    public function equals(self $other): bool
    {
        return get_object_vars($this) === get_object_vars($other);
    }

    /**
     * @return array<array-key, array<string, int|string|null>> The rows by their first column.
     */
    private static function fetchRows(PDO $database, string $npCommunicationId, string $sql): array
    {
        $query = $database->prepare($sql);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }
}
