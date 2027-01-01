<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\Catalog\StoredTitle;
use PSN100\GameAvailabilityStatus;
use PSN100\Merge\MergedGames;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\VersionComparison;
use PSN100\TrophyCounts;

/**
 * Describes the merged games whose versions don't have the same trophies, and what to do about them.
 */
final readonly class MergeDifferenceService
{
    public const int GAMES_PER_PAGE = 25;

    public function __construct(private PDO $database)
    {
    }

    /**
     * @param array<string, VersionComparison> $comparisons by the np communication id of the merged game
     * @return list<MergeDifference>
     */
    public function describe(array $comparisons): array
    {
        $npCommunicationIds = array_keys($comparisons);
        $trophyIds = [];

        foreach ($comparisons as $comparison) {
            $npCommunicationIds = [...$npCommunicationIds, ...array_keys($comparison->versions)];
            $trophyIds = [...$trophyIds, ...$comparison->findTrophies()];
        }

        $titles = $this->fetchTitles($npCommunicationIds);
        $trophies = $this->fetchTrophies($trophyIds);
        $differences = [];

        foreach ($comparisons as $npCommunicationId => $comparison) {
            $game = $titles[$npCommunicationId];
            $differences[] = new MergeDifference(
                (int) $game['id'],
                (string) $game['name'],
                (string) $game['platform'],
                GameAvailabilityStatus::fromInt((int) $game['status']),
                TrophyCounts::fromRow($game),
                (int) $game['owners'],
                self::listNames($trophies, $comparison->unusedTrophies, false),
                $comparison->unusedTrophies !== [] && !$comparison->hasNewTrophies()
                    ? MergeDifferenceStep::CloneAgain
                    : null,
                $this->describeVersions($npCommunicationId, $comparison, $titles, $trophies)
            );
        }

        return $differences;
    }

    /**
     * @param array<string, array<string, int|string|null>> $titles
     * @param array<int, array<string, int|string|null>> $trophies
     * @return list<MergeDifferenceVersion>
     */
    private function describeVersions(
        string $game,
        VersionComparison $comparison,
        array $titles,
        array $trophies,
    ): array {
        $titles = array_intersect_key($titles, $comparison->versions);
        $toConnect = $comparison->findVersionsToConnect();
        $mergeMethods = $this->findMergeMethods($game, $toConnect);
        $versions = [];

        foreach ($titles as $npCommunicationId => $title) {
            $difference = $comparison->versions[$npCommunicationId];
            $isIncomplete = $difference->missingTrophies !== [] || $difference->lacksNewTrophies;
            $step = match (true) {
                isset($mergeMethods[$npCommunicationId]) => MergeDifferenceStep::MergeAgain,
                // What the others lack is known when those are connected.
                $toConnect !== [] && !in_array($npCommunicationId, $toConnect, true) => null,
                $isIncomplete && !self::isVerified($title, array_diff_key($titles, [$npCommunicationId => true]))
                    => MergeDifferenceStep::Rescan,
                $toConnect !== [] => MergeDifferenceStep::Compare,
                $isIncomplete => MergeDifferenceStep::Split,
                $difference->newTrophies !== [] && $comparison->everyVersionHasNewTrophies()
                    => MergeDifferenceStep::Copy,
                default => null,
            };
            $versions[] = new MergeDifferenceVersion(
                (int) $title['id'],
                (string) $title['name'],
                (string) $title['platform'],
                $title['region'] === null ? null : (string) $title['region'],
                TrophyCounts::fromRow($title),
                (int) $title['owners'],
                self::listNames($trophies, $difference->newTrophies, $step === MergeDifferenceStep::Compare),
                self::listNames($trophies, $difference->missingTrophies, $step === MergeDifferenceStep::Compare),
                $difference->lacksNewTrophies && $toConnect === [],
                self::parseTime($title['changed_at']),
                self::parseTime($title['verified_at']),
                $step,
                $mergeMethods[$npCommunicationId] ?? null
            );
        }

        return $versions;
    }

    /**
     * Finds the versions whose new trophies the merged game certainly has, by comparing them as a merge does.
     *
     * @param list<string> $versions
     * @return array<string, MergeMethod|null> what connects most of the new trophies, by np communication id
     */
    private function findMergeMethods(string $game, array $versions): array
    {
        if ($versions === []) {
            return [];
        }

        $mergedGames = new MergedGames($this->database);
        $gameTrophies = StoredTitle::load($this->database, $game)->trophies;
        $mergeMethods = [];

        foreach ($versions as $version) {
            $mergeMethods[$version] = MergeMethod::findCertain(
                StoredTitle::load($this->database, $version)->trophies,
                $gameTrophies,
                $mergedGames->fetchConnections($version)
            );
        }

        return $mergeMethods;
    }

    /**
     * Whether a version has been compared with Sony since the last time that another one changed.
     *
     * @param array<string, int|string|null> $title
     * @param array<string, array<string, int|string|null>> $otherTitles
     */
    private static function isVerified(array $title, array $otherTitles): bool
    {
        return $title['verified_at'] !== null
            && $title['verified_at'] >= max(['', ...array_values(array_column($otherTitles, 'changed_at'))]);
    }

    /**
     * @param array<int, array<string, int|string|null>> $trophies by id
     * @param list<int> $trophyIds
     * @param bool $showsIds for a person who is going to merge them as single trophies
     * @return array<array-key, list<string>> by the name of the group
     */
    private static function listNames(array $trophies, array $trophyIds, bool $showsIds): array
    {
        $names = [];

        foreach (array_intersect_key($trophies, array_flip($trophyIds)) as $id => $trophy) {
            $names[(string) $trophy['group_name']][] = $trophy['name'] . ($showsIds ? " (trophy {$id})" : '');
        }

        return $names;
    }

    private static function parseTime(int|string|null $time): ?DateTimeImmutable
    {
        return $time === null ? null : new DateTimeImmutable((string) $time, new DateTimeZone('UTC'));
    }

    /**
     * @param list<string> $npCommunicationIds
     * @return array<string, array<string, int|string|null>> by np communication id, the oldest first
     */
    private function fetchTitles(array $npCommunicationIds): array
    {
        if ($npCommunicationIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($npCommunicationIds), '?'));
        $query = $this->database->prepare(
            "SELECT tt.np_communication_id, tt.id, tt.name, tt.platform, tt.bronze, tt.silver, tt.gold, tt.platinum,
                tt.verified_at, ttm.region, ttm.status, ttm.owners, (
                    SELECT MAX(tth.discovered_at)
                    FROM trophy_title_history tth
                    WHERE tth.trophy_title_id = tt.id
                ) AS changed_at
            FROM trophy_title tt
            LEFT JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.np_communication_id IN ({$placeholders})
            ORDER BY tt.id"
        );
        $query->execute($npCommunicationIds);

        return $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }

    /**
     * @param list<int> $trophyIds
     * @return array<int, array<string, int|string|null>> by id, in the order of their lists
     */
    private function fetchTrophies(array $trophyIds): array
    {
        if ($trophyIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare(
            "SELECT t.id, t.name, tg.name AS group_name
            FROM trophy t
            LEFT JOIN trophy_group tg ON tg.np_communication_id = t.np_communication_id AND tg.group_id = t.group_id
            WHERE t.id IN ({$placeholders})
            ORDER BY t.np_communication_id, t.order_id"
        );
        $query->execute($trophyIds);

        return $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }
}
