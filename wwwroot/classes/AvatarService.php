<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class AvatarService
{
    public function __construct(private PDO $database)
    {
    }

    public function countAvatars(): int
    {
        $normalStatus = PlayerStatus::NORMAL->value;

        $query = $this->database->prepare(
            "SELECT COUNT(DISTINCT avatar_url) FROM player WHERE status = {$normalStatus}"
        );
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * One page of the avatars that players use, the most common first. The total comes with the same query,
     * because both need every player's avatar.
     */
    public function getAvatars(int $page, int $limit): AvatarList
    {
        $limit = max($limit, 1);
        $page = RequestParameter::clampPage($page);
        $offset = ($page - 1) * $limit;
        $normalStatus = PlayerStatus::NORMAL->value;

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                COUNT(*) AS count,
                avatar_url,
                COUNT(*) OVER () AS total
            FROM
                player p
            WHERE
                p.status = {$normalStatus}
            GROUP BY
                avatar_url
            ORDER BY
                count DESC,
                avatar_url
            LIMIT
                :offset, :limit
            SQL
        );
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        /** @var list<array{count: int|string, avatar_url: string|null, total: int|string}> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return new AvatarList(
            array_map(
                static fn (array $row): Avatar => new Avatar((string) $row['avatar_url'], (int) $row['count']),
                $rows
            ),
            (int) (array_first($rows)['total'] ?? 0)
        );
    }
}
