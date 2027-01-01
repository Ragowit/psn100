<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PSN100\GameAvailabilityStatus;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\TrophyMatcher;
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
            $mergeMethods = self::findMergeMethods($comparison, $trophies);
            $differences[] = new MergeDifference(
                (int) $game['id'],
                (string) $game['name'],
                (string) $game['platform'],
                GameAvailabilityStatus::fromInt((int) $game['status']),
                TrophyCounts::fromRow($game),
                (int) $game['owners'],
                self::listNames(self::pick($trophies, $comparison->unusedTrophies)),
                $comparison->unusedTrophies !== [] && $mergeMethods === [] ? MergeDifferenceStep::CloneAgain : null,
                self::describeVersions($comparison, $titles, $trophies, $mergeMethods)
            );
        }

        return $differences;
    }

    /**
     * @param array<string, array<string, int|string|null>> $titles
     * @param array<int, array<string, int|string|null>> $trophies
     * @param array<string, MergeMethod> $mergeMethods
     * @return list<MergeDifferenceVersion>
     */
    private static function describeVersions(
        VersionComparison $comparison,
        array $titles,
        array $trophies,
        array $mergeMethods,
    ): array {
        $titles = array_intersect_key($titles, $comparison->versions);
        $versions = [];

        foreach ($titles as $npCommunicationId => $title) {
            $difference = $comparison->versions[$npCommunicationId];
            $newTrophies = self::pick($trophies, $difference->newTrophies);
            $missingTrophies = self::pick($trophies, $difference->missingTrophies);
            $versions[] = new MergeDifferenceVersion(
                (int) $title['id'],
                (string) $title['name'],
                (string) $title['platform'],
                $title['region'] === null ? null : (string) $title['region'],
                TrophyCounts::fromRow($title),
                (int) $title['owners'],
                self::listNames($newTrophies),
                self::listNames($missingTrophies),
                $difference->lacksNewTrophies && $mergeMethods === [],
                self::parseTime($title['changed_at']),
                self::parseTime($title['verified_at']),
                match (true) {
                    isset($mergeMethods[$npCommunicationId]) => MergeDifferenceStep::MergeAgain,
                    // What the others lack is known when those are merged.
                    $mergeMethods !== [] => null,
                    $missingTrophies !== [], $difference->lacksNewTrophies
                        => self::isVerified($title, array_diff_key($titles, [$npCommunicationId => true]))
                            ? MergeDifferenceStep::Split
                            : MergeDifferenceStep::Rescan,
                    $newTrophies !== [] && $comparison->everyVersionHasNewTrophies() => MergeDifferenceStep::Copy,
                    default => null,
                },
                $mergeMethods[$npCommunicationId] ?? null
            );
        }

        return $versions;
    }

    /**
     * Finds the versions whose new trophies are in the merged game already, from another version.
     *
     * @param array<int, array<string, int|string|null>> $trophies
     * @return array<string, MergeMethod> what pairs most of the new trophies, by np communication id
     */
    private static function findMergeMethods(VersionComparison $comparison, array $trophies): array
    {
        $mergeMethods = [];

        foreach ($comparison->versions as $npCommunicationId => $version) {
            $newTrophies = self::pick($trophies, $version->newTrophies);
            $gameTrophies = self::pick($trophies, [...$version->missingTrophies, ...$comparison->unusedTrophies]);
            $mostPairs = 0;

            foreach (MergeMethod::cases() as $method) {
                $pairs = $method->pair($newTrophies, $gameTrophies);

                if (
                    count($pairs) > $mostPairs
                    && TrophyMatcher::findDoubtfulPairs($newTrophies, $gameTrophies, $pairs) === []
                ) {
                    $mergeMethods[$npCommunicationId] = $method;
                    $mostPairs = count($pairs);
                }
            }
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
     * @param list<int> $trophyIds of the same title
     * @return array<int, array<string, int|string|null>> by order id
     */
    private static function pick(array $trophies, array $trophyIds): array
    {
        $picked = [];

        foreach (array_intersect_key($trophies, array_flip($trophyIds)) as $trophy) {
            $picked[(int) $trophy['order_id']] = $trophy;
        }

        return $picked;
    }

    /**
     * @param array<int, array<string, int|string|null>> $trophies
     * @return array<array-key, list<string>> by the name of the group
     */
    private static function listNames(array $trophies): array
    {
        $names = [];

        foreach ($trophies as $trophy) {
            $names[(string) $trophy['group_name']][] = (string) $trophy['name'];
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
            "SELECT t.id, t.order_id, t.group_id, t.type, t.name, t.detail, t.icon_url, tg.name AS group_name
            FROM trophy t
            LEFT JOIN trophy_group tg ON tg.np_communication_id = t.np_communication_id AND tg.group_id = t.group_id
            WHERE t.id IN ({$placeholders})
            ORDER BY t.np_communication_id, t.order_id"
        );
        $query->execute($trophyIds);

        return $query->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
    }
}
