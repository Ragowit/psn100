<?php

declare(strict_types=1);

use PSN100\Admin\IgdbStatusService;
use PSN100\Admin\IgdbUnlinkedSort;
use PSN100\GameAvailabilityStatus;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\Paginator;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbStatusServiceTest extends TestCase
{
    private PDO $database;

    private IgdbStatusService $service;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->database->exec(
            <<<'SQL'
            DROP TABLE log;
            CREATE TABLE log (id INTEGER PRIMARY KEY AUTOINCREMENT, time TEXT NOT NULL, message TEXT NOT NULL);
            CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, name TEXT NOT NULL, platform TEXT NOT NULL DEFAULT 'PS4');
            CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, status INTEGER NOT NULL DEFAULT 0, owners INTEGER NOT NULL DEFAULT 0);
            SQL
        );
        $this->service = new IgdbStatusService(
            $this->database,
            static fn(): DateTimeImmutable => new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC'))
        );

        // 1-2 linked (admin, automatic), 3 merged and linked, 4-7 unlinked.
        foreach (range(1, 7) as $id) {
            $np = sprintf('NPWR%05d_00', $id);
            $this->database->prepare('INSERT INTO trophy_title (id, np_communication_id, name) VALUES (?, ?, ?)')
                ->execute([$id, $np, 'Game ' . $id]);
            $this->database->prepare('INSERT INTO trophy_title_meta (np_communication_id, status) VALUES (?, ?)')
                ->execute([$np, $id === 3 ? 2 : 0]);
        }
        $this->link('NPWR00001_00', 10, IgdbLinkSource::Admin, null);
        $this->link('NPWR00002_00', 20, IgdbLinkSource::Automatic, '2026-12-20 10:00:00');
        $this->link('NPWR00003_00', 30, IgdbLinkSource::Automatic, null);
        $this->database->exec(
            "INSERT INTO igdb_game (id, name, url, playstation_store_url, igdb_updated_at) VALUES
                (10, 'Ten', 'https://www.igdb.com/games/ten', 'https://store.playstation.com/concept/1', ''),
                (20, 'Twenty', '', NULL, '')"
        );

        // 2: linked today; 4: no match today; 5: ambiguous 40 days ago (due again); 6: open suggestion; 7: never tried.
        $this->attempt('NPWR00002_00', IgdbMatchResult::Linked, 1, '2026-12-21 11:50:00');
        $this->attempt('NPWR00004_00', IgdbMatchResult::NoMatch, 0, '2026-12-21 11:40:00');
        $this->attempt('NPWR00005_00', IgdbMatchResult::Ambiguous, 3, '2026-11-11 08:00:00');
        $this->database->exec(
            "INSERT INTO igdb_submission (np_communication_id, kind, ip_address) VALUES
                ('NPWR00006_00', 1, '192.0.2.1'), ('NPWR00006_00', 1, '192.0.2.2')"
        );

        $this->database->exec(
            "INSERT INTO igdb_state (name, value, updated_at) VALUES
                ('last_full_sync', '1797765367', '2026-12-20 11:16:07'),
                ('filter_options:genre', '{}', '2026-12-21 11:50:30'),
                ('filter_options:theme', '{}', '2026-12-21 11:50:31')"
        );
        $this->database->exec(
            "INSERT INTO log (time, message) VALUES
                ('2026-12-21 11:00:00', 'IGDB sync (new links) failed, retrying in 60 s: HTTP 500'),
                ('2026-12-21 11:30:00', 'Something else'),
                ('2026-12-21 11:45:00', 'IGDB automatic match skipped NPWR00004_00: HTTP 400'),
                ('2026-11-01 00:00:00', 'IGDB sync (old) failed, retrying in 60 s: too old')"
        );
    }

    public function testSummarizesCronLinksAndMatching(): void
    {
        $summary = $this->service->summary();

        $this->assertSame('2026-12-21 11:50:31', $summary->lastRunFinishedAt?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 11:16:07', $summary->lastFullRefreshAt?->format('Y-m-d H:i:s'));
        $this->assertSame(null, $summary->lastChangedRefreshAt);
        $this->assertSame('2026-12-21 11:00:00', $summary->lastFailureAt?->format('Y-m-d H:i:s'));
        $this->assertSame('IGDB sync (new links) failed, retrying in 60 s: HTTP 500', $summary->lastFailureMessage);

        $this->assertSame(6, $summary->trophyLists);
        $this->assertSame([IgdbLinkSource::Admin->value => 1, IgdbLinkSource::Automatic->value => 1], $summary->linksBySource);
        $this->assertSame(2, $summary->linkedLists());
        $this->assertSame(4, $summary->unlinkedLists());
        $this->assertSame(1, $summary->missingOnIgdb);
        $this->assertSame(2, $summary->igdbGames);
        $this->assertSame(1, $summary->igdbGamesWithStoreLink);

        $this->assertSame([1 => 1, 2 => 1, 3 => 1], $summary->attemptsByResult);
        $this->assertSame([1 => 1, 2 => 1], $summary->recentAttemptsByResult);
        $this->assertSame(1, $summary->neverTried);
        $this->assertSame(1, $summary->dueForRetry);
        $this->assertSame(1, $summary->waitingForRetry);
        $this->assertSame(1, $summary->withOpenSubmission);
        $this->assertSame(2, $summary->matchQueue());
        $this->assertSame(1, $summary->openSubmissionLists);
    }

    public function testListsUnlinkedListsWithoutMergedOnesNewestOrOldestFirst(): void
    {
        $this->database->exec(
            "INSERT INTO trophy_title (id, np_communication_id, name) VALUES (8, 'NPWR00008_00', 'Merged child');
            INSERT INTO trophy_title_meta (np_communication_id, status) VALUES ('NPWR00008_00', 2);
            UPDATE trophy_title_meta SET owners = 1234, status = 1 WHERE np_communication_id = 'NPWR00005_00'"
        );

        $newest = $this->service->unlinkedLists(IgdbUnlinkedSort::Newest, new Paginator(1, 4, 50));
        $this->assertSame([7, 6, 5, 4], array_map(static fn($list): int => $list->gameId, $newest));
        $this->assertSame(
            [7, 6, 5, 4],
            array_map(static fn($list): int => $list->gameId, array_reverse($this->service->unlinkedLists(IgdbUnlinkedSort::Oldest, new Paginator(1, 4, 50))))
        );

        $this->database->exec("UPDATE trophy_title_meta SET owners = 50 WHERE np_communication_id IN ('NPWR00004_00', 'NPWR00007_00')");
        $this->assertSame(
            [5, 7, 4, 6],
            array_map(static fn($list): int => $list->gameId, $this->service->unlinkedLists(IgdbUnlinkedSort::MostOwners, new Paginator(1, 4, 50)))
        );

        [$never, $suggested, $ambiguous, $noMatch] = $newest;
        $this->assertSame(null, $never->lastResult);
        $this->assertSame(null, $never->lastAttemptAt);
        $this->assertTrue($suggested->hasOpenSubmission);
        $this->assertFalse($never->hasOpenSubmission);
        $this->assertSame(IgdbMatchResult::Ambiguous, $ambiguous->lastResult);
        $this->assertSame('2026-11-11 08:00:00', $ambiguous->lastAttemptAt?->format('Y-m-d H:i:s'));
        $this->assertSame(1234, $ambiguous->owners);
        $this->assertSame(GameAvailabilityStatus::DELISTED, $ambiguous->status);
        $this->assertSame(IgdbMatchResult::NoMatch, $noMatch->lastResult);
        $this->assertSame('Game 4', $noMatch->name);
        $this->assertSame('NPWR00004_00', $noMatch->npCommunicationId);

        $this->assertSame(
            [5, 4],
            array_map(
                static fn($list): int => $list->gameId,
                $this->service->unlinkedLists(IgdbUnlinkedSort::Newest, new Paginator(2, 4, 2))
            )
        );
    }

    public function testUnlinkedSortFallsBackToNewest(): void
    {
        $this->assertSame(IgdbUnlinkedSort::Oldest, IgdbUnlinkedSort::fromQuery('oldest'));
        $this->assertSame(IgdbUnlinkedSort::MostOwners, IgdbUnlinkedSort::fromQuery('owners'));
        $this->assertSame(IgdbUnlinkedSort::Newest, IgdbUnlinkedSort::fromQuery('bogus'));
        $this->assertSame(IgdbUnlinkedSort::Newest, IgdbUnlinkedSort::fromQuery(['oldest']));
        $this->assertSame(IgdbUnlinkedSort::Newest, IgdbUnlinkedSort::fromQuery(null));
    }

    public function testListsLatestAttemptsWithCurrentLink(): void
    {
        $attempts = $this->service->recentAttempts();

        $this->assertSame(['NPWR00002_00', 'NPWR00004_00', 'NPWR00005_00'], array_map(static fn($a): string => $a->npCommunicationId, $attempts));
        $this->assertSame(IgdbMatchResult::Linked, $attempts[0]->result);
        $this->assertSame(2, $attempts[0]->gameId);
        $this->assertSame('Game 2', $attempts[0]->gameName);
        $this->assertSame(20, $attempts[0]->linkedIgdbGameId);
        $this->assertSame('Twenty', $attempts[0]->linkedIgdbName);
        $this->assertSame(null, $attempts[1]->linkedIgdbGameId);
        $this->assertSame(3, $attempts[2]->matchingGames);

        $ambiguous = $this->service->recentAttempts(IgdbMatchResult::Ambiguous);
        $this->assertSame(['NPWR00005_00'], array_map(static fn($a): string => $a->npCommunicationId, $ambiguous));
        $this->assertSame(1, count($this->service->recentAttempts(null, 1)));
    }

    public function testShowsOnlyRecentIgdbLogLines(): void
    {
        $entries = $this->service->recentLogEntries();

        $this->assertSame(
            [
                'IGDB automatic match skipped NPWR00004_00: HTTP 400',
                'IGDB sync (new links) failed, retrying in 60 s: HTTP 500',
            ],
            array_map(static fn($entry): string => $entry->message, $entries)
        );
        $this->assertSame('2026-12-21 11:45:00', $entries[0]->time->format('Y-m-d H:i:s'));
    }

    public function testEmptyDatabaseGivesZerosAndNoTimes(): void
    {
        $this->database->exec(
            'DELETE FROM igdb_state; DELETE FROM log; DELETE FROM igdb_match_attempt; DELETE FROM igdb_link;'
            . ' DELETE FROM igdb_submission; DELETE FROM trophy_title_meta; DELETE FROM igdb_game;'
        );
        $summary = $this->service->summary();

        $this->assertSame(null, $summary->lastRunFinishedAt);
        $this->assertSame(null, $summary->lastFailureAt);
        $this->assertSame(0, $summary->trophyLists);
        $this->assertSame([], $summary->linksBySource);
        $this->assertSame(0, $summary->matchQueue());
        $this->assertSame([], $this->service->recentAttempts());
    }

    private function link(string $np, int $igdbId, IgdbLinkSource $source, ?string $missingAt): void
    {
        $this->database->prepare('INSERT INTO igdb_link (np_communication_id, igdb_game_id, source, missing_at) VALUES (?, ?, ?, ?)')
            ->execute([$np, $igdbId, $source->value, $missingAt]);
    }

    private function attempt(string $np, IgdbMatchResult $result, int $matchingGames, string $attemptedAt): void
    {
        $this->database->prepare('INSERT INTO igdb_match_attempt (np_communication_id, result, matching_games, attempted_at) VALUES (?, ?, ?, ?)')
            ->execute([$np, $result->value, $matchingGames, $attemptedAt]);
    }
}
