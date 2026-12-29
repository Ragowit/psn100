<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use PSN100\GameAvailabilityStatus;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\Igdb\IgdbStateRepository;
use PSN100\Paginator;

/**
 * Read-only figures for the IGDB status page: how the cron job is doing, how many trophy
 * lists are linked and what the automatic matcher has tried. Never calls IGDB.
 */
final readonly class IgdbStatusService
{
    public const int RECENT_ATTEMPTS = 50;

    /** The crontab runs cron/igdb.php every 10 minutes. */
    public const int RUN_INTERVAL_MINUTES = 10;

    /** A run older than this means the cron job is stuck or not running. */
    public const int STALE_AFTER_MINUTES = 30;

    public const int RECENT_LOG_ENTRIES = 20;

    public const int UNLINKED_PER_PAGE = 50;

    /** How far back the log is searched for IGDB lines. */
    private const string LOG_WINDOW = 'P14D';

    /** @var Closure(): DateTimeImmutable */
    private Closure $clock;

    /**
     * @param (Closure(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        private PDO $database,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn(): DateTimeImmutable => new DateTimeImmutable('now');
    }

    public function now(): DateTimeImmutable
    {
        return ($this->clock)()->setTimezone(new DateTimeZone('UTC'));
    }

    #[\NoDiscard]
    public function summary(): IgdbStatusSummary
    {
        $now = $this->now();
        $state = new IgdbStateRepository($this->database);
        $merged = GameAvailabilityStatus::MERGED->value;
        $retryBefore = $now->sub(new DateInterval(IgdbAutoMatcher::RETRY_INTERVAL))->format('Y-m-d H:i:s');

        $lastFailure = $this->fetchRow(
            "SELECT `time`, message FROM log WHERE `time` >= :since AND message LIKE 'IGDB sync (%'"
                . ' ORDER BY `time` DESC, id DESC LIMIT 1',
            [':since' => $now->sub(new DateInterval(self::LOG_WINDOW))->format('Y-m-d H:i:s')]
        );

        $queue = $this->fetchRow(
            <<<'SQL'
            SELECT
                SUM(CASE WHEN s.np_communication_id IS NULL AND a.np_communication_id IS NULL THEN 1 ELSE 0 END)
                    AS never_tried,
                SUM(CASE WHEN s.np_communication_id IS NULL AND a.attempted_at < :retry_before THEN 1 ELSE 0 END)
                    AS due_for_retry,
                SUM(CASE WHEN s.np_communication_id IS NULL AND a.attempted_at >= :retry_before_2 THEN 1 ELSE 0 END)
                    AS waiting,
                SUM(CASE WHEN s.np_communication_id IS NOT NULL THEN 1 ELSE 0 END) AS with_submission
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_link l ON l.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_match_attempt a ON a.np_communication_id = tt.np_communication_id
                LEFT JOIN (SELECT DISTINCT np_communication_id FROM igdb_submission) s
                    ON s.np_communication_id = tt.np_communication_id
            WHERE
                l.np_communication_id IS NULL
                AND ttm.status <> :merged
            SQL,
            [':retry_before' => $retryBefore, ':retry_before_2' => $retryBefore, ':merged' => $merged]
        );

        return new IgdbStatusSummary(
            lastRunFinishedAt: $this->parseTime($this->fetchValue(
                "SELECT MAX(updated_at) FROM igdb_state WHERE `name` LIKE 'filter!_options:%' ESCAPE '!'"
            )),
            lastFullRefreshAt: $state->getTime(IgdbStateRepository::LAST_FULL_SYNC),
            lastChangedRefreshAt: $state->getTime(IgdbStateRepository::LAST_CHANGED_SYNC),
            lastFailureAt: $this->parseTime($lastFailure['time'] ?? null),
            lastFailureMessage: isset($lastFailure['message']) ? (string) $lastFailure['message'] : null,
            trophyLists: (int) $this->fetchValue(
                'SELECT COUNT(*) FROM trophy_title_meta WHERE status <> :merged',
                [':merged' => $merged]
            ),
            linksBySource: $this->fetchCounts(
                'SELECT l.source, COUNT(*) FROM igdb_link l'
                    . ' JOIN trophy_title_meta ttm ON ttm.np_communication_id = l.np_communication_id'
                    . ' WHERE ttm.status <> :merged GROUP BY l.source',
                [':merged' => $merged]
            ),
            missingOnIgdb: (int) $this->fetchValue('SELECT COUNT(*) FROM igdb_link WHERE missing_at IS NOT NULL'),
            igdbGames: (int) $this->fetchValue('SELECT COUNT(*) FROM igdb_game'),
            igdbGamesWithStoreLink: (int) $this->fetchValue(
                'SELECT COUNT(*) FROM igdb_game WHERE playstation_store_url IS NOT NULL'
            ),
            attemptsByResult: $this->fetchCounts('SELECT result, COUNT(*) FROM igdb_match_attempt GROUP BY result'),
            recentAttemptsByResult: $this->fetchCounts(
                'SELECT result, COUNT(*) FROM igdb_match_attempt WHERE attempted_at >= :since GROUP BY result',
                [':since' => $now->sub(new DateInterval('P1D'))->format('Y-m-d H:i:s')]
            ),
            neverTried: (int) ($queue['never_tried'] ?? 0),
            dueForRetry: (int) ($queue['due_for_retry'] ?? 0),
            waitingForRetry: (int) ($queue['waiting'] ?? 0),
            withOpenSubmission: (int) ($queue['with_submission'] ?? 0),
            openSubmissionLists: (int) $this->fetchValue(
                'SELECT COUNT(DISTINCT np_communication_id) FROM igdb_submission'
            ),
        );
    }

    /**
     * The latest attempts, newest first, optionally only those with one result.
     *
     * @return list<IgdbStatusAttempt>
     */
    #[\NoDiscard]
    public function recentAttempts(?IgdbMatchResult $result = null, int $limit = self::RECENT_ATTEMPTS): array
    {
        $query = $this->database->prepare(sprintf(
            <<<'SQL'
            SELECT
                a.np_communication_id,
                a.result,
                a.matching_games,
                a.attempted_at,
                tt.id AS game_id,
                tt.`name` AS game_name,
                tt.platform,
                l.igdb_game_id AS linked_igdb_id,
                g.`name` AS linked_igdb_name,
                g.url AS linked_igdb_url
            FROM
                igdb_match_attempt a
                JOIN trophy_title tt ON tt.np_communication_id = a.np_communication_id
                LEFT JOIN igdb_link l ON l.np_communication_id = a.np_communication_id
                LEFT JOIN igdb_game g ON g.id = l.igdb_game_id
            %s
            ORDER BY
                a.attempted_at DESC,
                a.np_communication_id
            LIMIT %d
            SQL,
            $result === null ? '' : 'WHERE a.result = :result',
            max(1, min($limit, 500))
        ));
        if ($result !== null) {
            $query->bindValue(':result', $result->value, PDO::PARAM_INT);
        }
        $query->execute();

        $attempts = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $matchResult = IgdbMatchResult::tryFrom((int) $row['result']);
            $attemptedAt = $this->parseTime($row['attempted_at']);
            if ($matchResult === null || $attemptedAt === null) {
                continue;
            }

            $attempts[] = new IgdbStatusAttempt(
                (string) $row['np_communication_id'],
                (int) $row['game_id'],
                (string) $row['game_name'],
                (string) $row['platform'],
                $matchResult,
                (int) $row['matching_games'],
                $attemptedAt,
                $row['linked_igdb_id'] === null ? null : (int) $row['linked_igdb_id'],
                $row['linked_igdb_name'] === null ? null : (string) $row['linked_igdb_name'],
                $row['linked_igdb_url'] === null ? null : (string) $row['linked_igdb_url'],
            );
        }

        return $attempts;
    }

    /**
     * Trophy lists without an IGDB link, one page at a time. Lists merged into another are left
     * out; the list they were merged into is shown instead.
     *
     * @return list<IgdbUnlinkedList>
     */
    #[\NoDiscard]
    public function unlinkedLists(IgdbUnlinkedSort $sort, Paginator $paginator): array
    {
        $query = $this->database->prepare(sprintf(
            <<<'SQL'
            SELECT
                tt.id,
                tt.np_communication_id,
                tt.`name`,
                tt.platform,
                ttm.status,
                ttm.owners,
                a.result,
                a.attempted_at,
                EXISTS (
                    SELECT 1 FROM igdb_submission s WHERE s.np_communication_id = tt.np_communication_id
                ) AS has_submission
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_link l ON l.np_communication_id = tt.np_communication_id
                LEFT JOIN igdb_match_attempt a ON a.np_communication_id = tt.np_communication_id
            WHERE
                l.np_communication_id IS NULL
                AND ttm.status <> :merged
            ORDER BY
                %s
            LIMIT :limit OFFSET :offset
            SQL,
            $sort->orderBy()
        ));
        $query->bindValue(':merged', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->execute();

        $lists = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lists[] = new IgdbUnlinkedList(
                (int) $row['id'],
                (string) $row['np_communication_id'],
                (string) $row['name'],
                (string) $row['platform'],
                GameAvailabilityStatus::fromInt((int) $row['status']),
                (int) $row['owners'],
                $row['result'] === null ? null : IgdbMatchResult::tryFrom((int) $row['result']),
                $this->parseTime($row['attempted_at']),
                (bool) $row['has_submission'],
            );
        }

        return $lists;
    }

    /**
     * IGDB lines from the log in the last two weeks, newest first.
     *
     * @return list<IgdbStatusLogEntry>
     */
    #[\NoDiscard]
    public function recentLogEntries(int $limit = self::RECENT_LOG_ENTRIES): array
    {
        $query = $this->database->prepare(sprintf(
            "SELECT id, `time`, message FROM log WHERE `time` >= :since AND message LIKE 'IGDB%%'"
                . ' ORDER BY `time` DESC, id DESC LIMIT %d',
            max(1, min($limit, 200))
        ));
        $query->bindValue(
            ':since',
            $this->now()->sub(new DateInterval(self::LOG_WINDOW))->format('Y-m-d H:i:s'),
            PDO::PARAM_STR
        );
        $query->execute();

        $entries = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $time = $this->parseTime($row['time']);
            if ($time !== null) {
                $entries[] = new IgdbStatusLogEntry((int) $row['id'], $time, (string) $row['message']);
            }
        }

        return $entries;
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function fetchValue(string $sql, array $parameters = []): mixed
    {
        return $this->execute($sql, $parameters)->fetchColumn();
    }

    /**
     * @param array<string, string|int> $parameters
     * @return array<string, mixed>
     */
    private function fetchRow(string $sql, array $parameters = []): array
    {
        $row = $this->execute($sql, $parameters)->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : [];
    }

    /**
     * @param array<string, string|int> $parameters
     * @return array<int, int> first column => second column
     */
    private function fetchCounts(string $sql, array $parameters = []): array
    {
        $counts = [];
        foreach ($this->execute($sql, $parameters)->fetchAll(PDO::FETCH_NUM) as $row) {
            $counts[(int) $row[0]] = (int) $row[1];
        }
        ksort($counts);

        return $counts;
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function execute(string $sql, array $parameters): PDOStatement
    {
        $statement = $this->database->prepare($sql);
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();

        return $statement;
    }

    private function parseTime(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', substr($value, 0, 19), new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
