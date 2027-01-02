<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Player;
use PSN100\PlayerStatus;
use PSN100\PlayerTimelineEntry;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerTimelineServiceTest extends MysqlTestCase
{
    private PlayerTimelineService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlayerTimelineService($this->database);
    }

    public function testGameViewShowsWhenEachGameWasPlayed(): void
    {
        $this->addGame(1, 'Dated', ['2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-03-02 08:00:00'], 75);
        $this->addGame(2, 'No timestamps', ['2023-12-24 18:00:00', null, null]);
        $this->addGame(3, 'Nothing earned', ['2024-06-01 00:00:00', null, null], bronze: 0);
        $this->addGame(
            4,
            'Merged',
            ['2024-06-01 00:00:00', '2022-01-01 00:00:00', '2022-01-02 00:00:00'],
            status: GameAvailabilityStatus::MERGED
        );

        $timeline = $this->service->getTimelineData(self::createPlayer(), PlayerTimelineView::Games);

        $this->assertSame(
            [
                ['No timestamps', 'No timestamps', null, 0, '2023-12-24', '2023-12-24'],
                ['Dated', 'Dated', null, 75, '2024-01-10', '2024-03-02'],
            ],
            self::summarize($timeline?->getEntries() ?? [])
        );
        $this->assertSame('2023-12-01', $timeline?->getStartDate()->format('Y-m-d'));
        $this->assertSame('2024-04-01', $timeline?->getEndDate()->format('Y-m-d'));
    }

    public function testGroupViewSplitsTheGamesIntoTheBaseGameAndItsAddOns(): void
    {
        $this->addGame(1, 'Game', ['2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-05-01 10:00:00']);
        $this->addGroup(1, 'default', 'Base game', ['bronze', 'platinum'], ['2024-01-10 12:00:00', '2024-01-20 12:00:00']);
        $this->addGroup(1, '001', 'First add-on', ['bronze', 'silver'], ['2024-01-10 13:00:00', false]);
        $this->addGroup(1, '002', 'Not started', ['bronze'], [false]);
        $this->addGroup(1, '003', 'Only an unobtainable trophy', ['bronze', 'bronze'], ['2024-05-01 10:00:00'], 1);
        // Without add-ons the bar shows the stored progress.
        $this->addGame(2, 'No timestamps', ['2024-02-02 18:00:00', null, null], 49);
        $this->addGroup(2, 'default', 'Base game', ['bronze', 'bronze'], [null]);
        $this->addGame(
            3,
            'Merged',
            ['2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            status: GameAvailabilityStatus::MERGED
        );
        $this->addGroup(3, 'default', 'Base game', ['bronze'], ['2024-01-01 00:00:00']);
        // Another player has earned a trophy that the player hasn't.
        $this->fixture->execute(
            "INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned)
            SELECT id, 8, '2020-01-01', 1 FROM trophy WHERE group_id = '001' AND type = 'silver'"
        );

        $timeline = $this->service->getTimelineData(self::createPlayer(), PlayerTimelineView::Groups);

        // MySQL only warns about a hint that names a missing table or index, and then ignores it.
        $this->assertSame([], $this->database->query('SHOW WARNINGS')->fetchAll());
        $this->assertSame(
            [
                ['Game', 'Game', null, 100, '2024-01-10', '2024-01-20'],
                ['First add-on', 'Game: First add-on', '001', 33, '2024-01-10', '2024-01-10'],
                ['No timestamps', 'No timestamps', null, 49, '2024-02-02', '2024-02-02'],
                ['Only an unobtainable trophy', 'Game: Only an unobtainable trophy', '003', 0, '2024-05-01', '2024-05-01'],
            ],
            self::summarize($timeline?->getEntries() ?? [])
        );
        $this->assertSame('2024-01-01', $timeline?->getStartDate()->format('Y-m-d'));
        $this->assertSame('2024-06-01', $timeline?->getEndDate()->format('Y-m-d'));
    }

    public function testThereIsNoTimelineWithoutTrophiesOrWhenTheyAreNotShown(): void
    {
        $this->addGame(1, 'Game', ['2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-03-02 08:00:00']);

        foreach (PlayerTimelineView::cases() as $view) {
            $this->assertSame(null, $this->service->getTimelineData(new Player(9, 'Without games'), $view));

            foreach (PlayerStatus::cases() as $status) {
                $timeline = $this->service->getTimelineData(self::createPlayer($status), $view);

                $this->assertSame($status->isRestricted(), $timeline === null);
            }
        }
    }

    private static function createPlayer(PlayerStatus $status = PlayerStatus::NORMAL): Player
    {
        return new Player(7, 'Player', $status);
    }

    /**
     * @param list<string|null> $dates when the player last played it, and the first and the last trophy
     */
    private function addGame(
        int $id,
        string $name,
        array $dates,
        int $progress = 0,
        int $bronze = 1,
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
    ): void {
        $this->fixture->addGame("NPWR0000{$id}_00", ['id' => $id, 'name' => $name], ['status' => $status->value]);
        $this->fixture->addProgress("NPWR0000{$id}_00", '7', [
            'bronze' => $bronze,
            'progress' => $progress,
            'last_updated_date' => $dates[0],
            'first_trophy_date' => $dates[1],
            'last_trophy_date' => $dates[2],
        ]);
    }

    /**
     * @param list<string> $types of the trophies
     * @param list<string|false|null> $dates when the player earned each of them; false when it isn't earned
     * @param int $unobtainable how many of the first trophies can't be earned anymore
     */
    private function addGroup(
        int $gameId,
        string $groupId,
        string $name,
        array $types,
        array $dates,
        int $unobtainable = 0,
    ): void {
        $this->fixture->insert('trophy_group', [
            'np_communication_id' => "NPWR0000{$gameId}_00",
            'group_id' => $groupId,
            'name' => $name,
            ...array_count_values(array_slice($types, $unobtainable)),
        ]);

        foreach ($types as $index => $type) {
            $trophyId = $this->fixture->addTrophy(
                "NPWR0000{$gameId}_00",
                $groupId,
                10 * (int) $groupId + $index,
                $type,
                meta: ['status' => (int) ($index < $unobtainable)]
            );

            if (array_key_exists($index, $dates)) {
                $this->fixture->insert('trophy_earned', [
                    'trophy_id' => $trophyId,
                    'account_id' => 7,
                    'earned_date' => $dates[$index] ?: null,
                    'earned' => (int) ($dates[$index] !== false),
                ]);
            }
        }
    }

    /**
     * @param list<PlayerTimelineEntry> $entries
     * @return list<array{string, string, ?string, int, string, string}>
     */
    private static function summarize(array $entries): array
    {
        return array_map(
            static fn (PlayerTimelineEntry $entry): array => [
                $entry->getLabel(),
                $entry->getFullName(),
                parse_url($entry->getPath('player'), PHP_URL_FRAGMENT),
                $entry->getProgress(),
                $entry->getFirstTrophyDate()->format('Y-m-d'),
                $entry->getLastTrophyDate()->format('Y-m-d'),
            ],
            $entries
        );
    }
}
