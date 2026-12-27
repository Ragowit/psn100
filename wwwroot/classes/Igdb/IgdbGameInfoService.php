<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\CommaSeparatedValues;

/**
 * Reads the stored IGDB data for a trophy list. Never calls IGDB.
 */
final readonly class IgdbGameInfoService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Uses the list's own link, or the link of the merged list it belongs to.
     */
    public function findForTrophyTitle(
        string $npCommunicationId,
        ?string $parentNpCommunicationId,
        string $platforms
    ): ?IgdbGameInfo {
        $candidates = [$npCommunicationId];
        if ($parentNpCommunicationId !== null && $parentNpCommunicationId !== '') {
            $candidates[] = $parentNpCommunicationId;
        }

        foreach ($candidates as $candidate) {
            $info = $this->findByNpCommunicationId($candidate, $platforms);
            if ($info !== null) {
                return $info;
            }
        }

        return null;
    }

    private function findByNpCommunicationId(string $npCommunicationId, string $platforms): ?IgdbGameInfo
    {
        $query = $this->database->prepare(
            sprintf(
                <<<'SQL'
                SELECT
                    g.id,
                    g.`name`,
                    g.url,
                    g.playstation_store_url,
                    %s AS first_release_date
                FROM
                    igdb_link l
                    JOIN igdb_game g ON g.id = l.igdb_game_id
                WHERE
                    l.np_communication_id = :np_communication_id
                SQL,
                IgdbMergedReleaseDate::sql('l.np_communication_id')
            )
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $igdbGameId = (int) $row['id'];
        $firstReleaseDate = $this->parseDate($row['first_release_date'] ?? null);

        return new IgdbGameInfo(
            (string) $row['name'],
            (string) $row['url'],
            $firstReleaseDate,
            $this->findPlatformReleaseDates($igdbGameId, $platforms, $firstReleaseDate),
            $this->findGroups($igdbGameId),
            // Checked again on the way out, so only store.playstation.com links are ever rendered.
            is_string($row['playstation_store_url'] ?? null)
                ? IgdbStoreLink::normalize($row['playstation_store_url'])
                : null,
        );
    }

    /**
     * @return list<IgdbPlatformReleaseDate>
     */
    private function findPlatformReleaseDates(
        int $igdbGameId,
        string $platforms,
        ?DateTimeImmutable $firstReleaseDate
    ): array {
        $query = $this->database->prepare(
            'SELECT platform_id, release_date FROM igdb_release_date WHERE igdb_game_id = :igdb_game_id'
        );
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();

        $datesByPlatformId = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $date = $this->parseDate($row['release_date'] ?? null);
            if ($date !== null) {
                $datesByPlatformId[(int) $row['platform_id']] = $date;
            }
        }

        $result = [];
        foreach (CommaSeparatedValues::parseUppercaseTrimmed($platforms) as $label) {
            foreach (IgdbPlatform::idsForLabel($label) as $platformId) {
                if (!isset($datesByPlatformId[$platformId])) {
                    continue;
                }

                $date = $datesByPlatformId[$platformId];
                if ($firstReleaseDate === null || $date->format('Y-m-d') !== $firstReleaseDate->format('Y-m-d')) {
                    $result[] = new IgdbPlatformReleaseDate($label, $date);
                }

                break;
            }
        }

        return $result;
    }

    /**
     * @return list<IgdbGameInfoGroup>
     */
    private function findGroups(int $igdbGameId): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                ge.relation,
                e.id,
                e.`name`
            FROM
                igdb_game_entity ge
                JOIN igdb_entity e ON e.type = ge.entity_type AND e.id = ge.entity_id
            WHERE
                ge.igdb_game_id = :igdb_game_id
            ORDER BY
                ge.relation,
                ge.position
            SQL
        );
        $query->bindValue(':igdb_game_id', $igdbGameId, PDO::PARAM_INT);
        $query->execute();

        $valuesByRelation = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $valuesByRelation[(int) $row['relation']][] = new IgdbGameInfoValue(
                (int) $row['id'],
                (string) $row['name']
            );
        }

        $groups = [];
        foreach (IgdbRelation::displayLabels() as $relation => $label) {
            if (($valuesByRelation[$relation] ?? []) !== []) {
                $groups[] = new IgdbGameInfoGroup(IgdbRelation::from($relation), $label, $valuesByRelation[$relation]);
            }
        }

        return $groups;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10), new DateTimeZone('UTC'));

        return $date === false ? null : $date;
    }
}
