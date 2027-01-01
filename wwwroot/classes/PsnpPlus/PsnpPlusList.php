<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\DatabaseTransaction;
use PSN100\TrophyMetaStatus;

/**
 * The list of PSNP+ as it was when it was last downloaded, and how it differs from our own unobtainable trophies.
 */
final readonly class PsnpPlusList
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @param non-empty-list<PsnpPlusGame> $games
     */
    public function replace(array $games): void
    {
        DatabaseTransaction::run($this->database, function () use ($games): void {
            $this->database->prepare('DELETE FROM psnp_plus_game')->execute();
            $query = $this->database->prepare(
                <<<'SQL'
                INSERT INTO psnp_plus_game (psnprofiles_id, trophies, note)
                SELECT
                    psnprofiles_id,
                    trophies,
                    note
                FROM
                    JSON_TABLE(
                        ?,
                        '$[*]' COLUMNS (
                            psnprofiles_id int UNSIGNED PATH '$.psnprofilesId' ERROR ON ERROR,
                            trophies json PATH '$.trophies',
                            note text PATH '$.note' ERROR ON ERROR
                        )
                    ) AS game
                SQL
            );
            $query->execute([json_encode($games, JSON_THROW_ON_ERROR)]);
        });
    }

    /**
     * Stops reporting that a game is missing, such as one that was never released. If we get it, it is compared.
     */
    public function hideMissingGame(int $psnprofilesId): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psnp_plus_hidden_game (psnprofiles_id) VALUES (?)
            ON DUPLICATE KEY UPDATE psnprofiles_id = psnp_plus_hidden_game.psnprofiles_id'
        );
        $query->execute([$psnprofilesId]);
    }

    public function showMissingGame(int $psnprofilesId): void
    {
        $query = $this->database->prepare('DELETE FROM psnp_plus_hidden_game WHERE psnprofiles_id = ?');
        $query->execute([$psnprofilesId]);
    }

    /**
     * @return ?PsnpPlusReport null before the first download, when every unobtainable trophy would be a difference
     */
    #[\NoDiscard]
    public function compare(): ?PsnpPlusReport
    {
        $query = $this->database->prepare('SELECT MAX(saved_at) FROM psnp_plus_game');
        $query->execute();
        $savedAt = $query->fetchColumn();

        return is_string($savedAt)
            ? new PsnpPlusReport(
                new DateTimeImmutable($savedAt, new DateTimeZone('UTC')),
                $this->findMissingGames(false),
                $this->findMissingGames(true),
                $this->findDifferences(),
                $this->findUnlistedGames()
            )
            : null;
    }

    /**
     * @return list<int>
     */
    private function findMissingGames(bool $isHidden): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                listed.psnprofiles_id
            FROM
                psnp_plus_game listed
                LEFT JOIN psnp_plus_hidden_game hidden ON hidden.psnprofiles_id = listed.psnprofiles_id
            WHERE
                (hidden.psnprofiles_id IS NOT NULL) = ?
                AND NOT EXISTS (
                    SELECT 1
                    FROM trophy_title_meta ttm
                    WHERE ttm.psnprofiles_id = listed.psnprofiles_id
                )
            ORDER BY
                listed.psnprofiles_id
            SQL
        );
        $query->execute([(int) $isHidden]);

        return array_map(intval(...), array_values($query->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @return list<PsnpPlusDifference>
     */
    private function findDifferences(): array
    {
        $unobtainable = TrophyMetaStatus::Unobtainable->value;

        return $this->fetchDifferences(
            <<<SQL
            SELECT
                tt.id AS game_id,
                tt.name AS game_name,
                ttm.psnprofiles_id,
                t.order_id + 1 AS number,
                t.id AS trophy_id,
                tm.status
            FROM
                psnp_plus_game listed
                JOIN trophy_title_meta ttm ON ttm.psnprofiles_id = listed.psnprofiles_id
                JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id
                JOIN trophy t ON t.np_communication_id = ttm.np_communication_id
                JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE
                (tm.status = {$unobtainable})
                <> (0 MEMBER OF (listed.trophies) OR t.order_id + 1 MEMBER OF (listed.trophies))
            UNION ALL
            SELECT
                tt.id,
                tt.name,
                ttm.psnprofiles_id,
                listed_trophy.number,
                NULL,
                NULL
            FROM
                psnp_plus_game listed
                JOIN JSON_TABLE(listed.trophies, '$[*]' COLUMNS (number int PATH '$')) listed_trophy
                JOIN trophy_title_meta ttm ON ttm.psnprofiles_id = listed.psnprofiles_id
                JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id
                LEFT JOIN trophy t ON t.np_communication_id = ttm.np_communication_id
                    AND t.order_id = listed_trophy.number - 1
            WHERE
                listed_trophy.number > 0
                AND t.id IS NULL
            ORDER BY
                game_name,
                game_id,
                number
            SQL
        );
    }

    /**
     * @return list<PsnpPlusDifference>
     */
    private function findUnlistedGames(): array
    {
        $unobtainable = TrophyMetaStatus::Unobtainable->value;

        return $this->fetchDifferences(
            <<<SQL
            SELECT
                tt.id AS game_id,
                tt.name AS game_name,
                ttm.psnprofiles_id,
                t.order_id + 1 AS number,
                t.id AS trophy_id,
                tm.status
            FROM
                trophy_meta tm
                JOIN trophy t ON t.id = tm.trophy_id
                JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
                LEFT JOIN psnp_plus_game listed ON listed.psnprofiles_id = ttm.psnprofiles_id
            WHERE
                tm.status = {$unobtainable}
                AND t.np_communication_id LIKE 'N%'
                AND listed.psnprofiles_id IS NULL
            ORDER BY
                game_name,
                game_id,
                number
            SQL
        );
    }

    /**
     * @param string $sql selects the trophies that aren't the same
     * @return list<PsnpPlusDifference> one for each game
     */
    private function fetchDifferences(string $sql): array
    {
        $query = $this->database->prepare($sql);
        $query->execute();
        $games = [];

        while (is_array($row = $query->fetch(PDO::FETCH_ASSOC))) {
            $games[(int) $row['game_id']][] = $row;
        }

        return array_values(array_map(PsnpPlusDifference::fromRows(...), $games));
    }
}
