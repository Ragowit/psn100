<?php

declare(strict_types=1);

namespace PSN100;

class PlayerRepository
{
    /**
     * Which players (p) the address of a game or a trophy can name. Not those with a private profile, or the page
     * would show what the profile hides. Private cheaters keep the cheater status, so only private_since tells.
     */
    public const string IS_VISIBLE_SQL = 'p.status <> ' . PlayerStatus::PRIVATE_PROFILE->value
        . ' AND p.private_since IS NULL';

    private const string SQL_UPSERT_FROM_PSN_PROFILE_MYSQL = <<<'SQL'
        INSERT INTO player (
            account_id,
            online_id,
            country,
            avatar_url,
            plus,
            about_me
        )
        VALUES (
            :account_id,
            :online_id,
            :country,
            :avatar_url,
            :plus,
            :about_me
        ) AS new ON DUPLICATE KEY
        UPDATE
            online_id = new.online_id,
            avatar_url = new.avatar_url,
            plus = new.plus,
            about_me = new.about_me
        SQL;
    private const string SQL_UPSERT_FROM_PSN_PROFILE_SQLITE = <<<'SQL'
        INSERT INTO player (
            account_id,
            online_id,
            country,
            avatar_url,
            plus,
            about_me
        )
        VALUES (
            :account_id,
            :online_id,
            :country,
            :avatar_url,
            :plus,
            :about_me
        )
        ON CONFLICT(account_id) DO UPDATE SET
            online_id = excluded.online_id,
            avatar_url = excluded.avatar_url,
            plus = excluded.plus,
            about_me = excluded.about_me
        SQL;

    public function __construct(private readonly \PDO $database)
    {
    }

    public function upsertFromPsnProfile(
        string $accountId,
        string $onlineId,
        string $country,
        string $avatarUrl,
        bool $hasPlus,
        string $aboutMe,
    ): void {
        $query = $this->database->prepare($this->upsertFromPsnProfileSql());
        $query->bindValue(':account_id', $accountId, \PDO::PARAM_STR);
        $query->bindValue(':online_id', $onlineId, \PDO::PARAM_STR);
        $query->bindValue(':country', strtolower($country), \PDO::PARAM_STR);
        $query->bindValue(':avatar_url', $avatarUrl, \PDO::PARAM_STR);
        $query->bindValue(':plus', $hasPlus, \PDO::PARAM_BOOL);
        $query->bindValue(':about_me', $aboutMe, \PDO::PARAM_STR);
        $query->execute();
    }

    private function upsertFromPsnProfileSql(): string
    {
        if ($this->database->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return self::SQL_UPSERT_FROM_PSN_PROFILE_SQLITE;
        }

        return self::SQL_UPSERT_FROM_PSN_PROFILE_MYSQL;
    }

    public function findByOnlineId(string $onlineId): ?Player
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                p.*,
                r.ranking,
                r.ranking_country,
                r.rarity_ranking,
                r.rarity_ranking_country,
                r.in_game_rarity_ranking,
                r.in_game_rarity_ranking_country
            FROM
                player p
                LEFT JOIN player_ranking r ON r.account_id = p.account_id
            WHERE
                p.online_id = :online_id
            SQL
        );
        $query->bindValue(':online_id', $onlineId, \PDO::PARAM_STR);
        $query->execute();
        $row = $query->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? Player::fromRow($row) : null;
    }
}
