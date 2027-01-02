<?php

declare(strict_types=1);

use PSN100\History\GameHistory;
use PSN100\History\HistoryGroup;
use PSN100\History\HistoryTrophy;
use PSN100\History\HistoryValue;
use PSN100\History\HistoryVersion;
use PSN100\TrophyHistoryRecorder;

require_once __DIR__ . '/MysqlTestCase.php';

/**
 * The versions are saved by the class that saves them when a game is scanned.
 */
final class GameHistoryTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame(
            'NPWR00001_00',
            ['id' => 42, 'detail' => 'A race.', 'icon_url' => 'race.png', 'set_version' => '01.00']
        );
        $this->addGroup('default', 'Race');
        $this->addTrophy('default', 0, 'Win', 10);
        $this->addTrophy('default', 1, 'Lose');
    }

    public function testShowsWhatIsNewAndWhatChangedInEachVersionTheLatestFirst(): void
    {
        $this->record('2026-01-02 03:04:05');
        $this->fixture->execute("UPDATE trophy_title SET set_version = '01.10', icon_url = 'new.png'");
        $this->fixture->execute("UPDATE trophy_group SET name = 'Race: Gold'");
        $this->fixture->execute(
            "UPDATE trophy SET detail = 'Win 20 races', progress_target_value = 20 WHERE name = 'Win'"
        );
        $this->addGroup('001', 'Boats');
        $this->addTrophy('001', 2, 'Sink');
        $this->record('2026-02-03 04:05:06');

        $this->assertSame(
            [
                '2026-02-03T04:05:06+00:00' => [
                    'title' => ['01.00 → 01.10', 'A race.', 'race.png → new.png'],
                    'groups' => [
                        'default' => ['Race → Race: Gold', 'About Race', 'Race.png'],
                        '001' => ['new Boats', 'new About Boats', 'new Boats.png'],
                    ],
                    'trophies' => [
                        'default:0' => ['Win', 'About Win → Win 20 races', '10 → 20', 'Win.png'],
                        '001:2' => ['new Sink', 'new About Sink', 'new -', 'new Sink.png'],
                    ],
                ],
                '2026-01-02T03:04:05+00:00' => [
                    'title' => ['new 01.00', 'new A race.', 'new race.png'],
                    'groups' => ['default' => ['new Race', 'new About Race', 'new Race.png']],
                    'trophies' => [
                        'default:0' => ['new Win', 'new About Win', 'new 10', 'new Win.png'],
                        'default:1' => ['new Lose', 'new About Lose', 'new -', 'new Lose.png'],
                    ],
                ],
            ],
            $this->describeHistory()
        );
    }

    public function testAVersionInWhichNothingChangedIsLeftOut(): void
    {
        $this->record('2026-01-01 00:00:00');
        $this->record('2026-01-02 00:00:00');
        $this->fixture->execute("UPDATE trophy_title SET set_version = '01.01'");
        $this->record('2026-01-03 00:00:00');
        $this->record('2026-01-04 00:00:00');

        $history = $this->describeHistory();

        $this->assertSame(['2026-01-03T00:00:00+00:00', '2026-01-01T00:00:00+00:00'], array_keys($history));
        $this->assertSame(
            ['title' => ['01.00 → 01.01', 'A race.', 'race.png'], 'groups' => [], 'trophies' => []],
            array_first($history)
        );
    }

    public function testEachPartOfAVersionIsEnoughToShowIt(): void
    {
        $changes = [
            "UPDATE trophy_title SET detail = 'Races.'",
            "UPDATE trophy_title SET icon_url = 'races.png'",
            "UPDATE trophy_group SET name = 'Races'",
            "UPDATE trophy_group SET detail = 'Base game'",
            "UPDATE trophy_group SET icon_url = 'base.png'",
            "UPDATE trophy SET name = 'WIN' WHERE order_id = 0",
            "UPDATE trophy SET detail = 'Win a race' WHERE order_id = 0",
            "UPDATE trophy SET progress_target_value = 5 WHERE order_id = 1",
            "UPDATE trophy SET icon_url = 'first.png' WHERE order_id = 0",
        ];
        $this->record('2026-01-01 00:00:00');

        foreach ($changes as $day => $change) {
            $this->fixture->execute($change);
            $this->record(sprintf('2026-02-%02d 00:00:00', $day + 1));
        }

        // Only the letters' case differs in one of them, which the database would call the same name.
        $this->assertSame(
            [
                ['title' => [], 'groups' => [], 'trophies' => ['default:0' => ['Win.png → first.png']]],
                ['title' => [], 'groups' => [], 'trophies' => ['default:1' => ['- → 5']]],
                ['title' => [], 'groups' => [], 'trophies' => ['default:0' => ['About Win → Win a race']]],
                ['title' => [], 'groups' => [], 'trophies' => ['default:0' => ['Win → WIN']]],
                ['title' => [], 'groups' => ['default' => ['Race.png → base.png']], 'trophies' => []],
                ['title' => [], 'groups' => ['default' => ['About Race → Base game']], 'trophies' => []],
                ['title' => [], 'groups' => ['default' => ['Race → Races']], 'trophies' => []],
                ['title' => ['race.png → races.png'], 'groups' => [], 'trophies' => []],
                ['title' => ['A race. → Races.'], 'groups' => [], 'trophies' => []],
            ],
            array_map(
                self::leaveOutWhatIsTheSame(...),
                array_slice(array_values($this->describeHistory()), 0, count($changes))
            )
        );
    }

    public function testAnEmptyTextIsNoChangeButTheNextOneIs(): void
    {
        $this->record('2026-01-01 00:00:00');
        $this->fixture->execute("UPDATE trophy SET detail = '', progress_target_value = NULL");
        $this->record('2026-01-02 00:00:00');
        $this->fixture->execute("UPDATE trophy SET detail = '0', progress_target_value = 0 WHERE order_id = 0");
        $this->record('2026-01-03 00:00:00');

        $history = $this->describeHistory();

        $this->assertSame(['2026-01-03T00:00:00+00:00', '2026-01-01T00:00:00+00:00'], array_keys($history));
        $this->assertSame(
            ['default:0' => ['Win', '- → 0', '- → 0', 'Win.png']],
            array_first($history)['trophies']
        );
    }

    public function testWhatIsNewIsShownEvenIfItHasNoTexts(): void
    {
        $this->record('2026-01-01 00:00:00');
        $this->fixture->insert(
            'trophy_group',
            ['np_communication_id' => 'NPWR00001_00', 'group_id' => '001', 'name' => '']
        );
        $this->record('2026-01-02 00:00:00');
        $this->fixture->addTrophy('NPWR00001_00', '001', 2, 'bronze', ['name' => '']);
        $this->record('2026-01-03 00:00:00');

        $history = array_values($this->describeHistory());

        $this->assertCount(3, $history);
        $this->assertSame(['001:2' => ['new -', 'new -', 'new -', 'new -']], $history[0]['trophies']);
        $this->assertSame(['001' => ['new -', 'new -', 'new -']], $history[1]['groups']);
    }

    public function testWhatWasGoneIsComparedWithTheLatestVersionThatHadIt(): void
    {
        $ids = [];
        foreach (['Win', 'Win', 'Come first'] as $day => $name) {
            $this->fixture->execute('UPDATE trophy SET name = ? WHERE order_id = 0', [$name]);
            $ids[] = $this->record(sprintf('2026-01-%02d 00:00:00', $day + 1));
        }
        $this->fixture->execute('DELETE FROM trophy_history WHERE title_history_id = ? AND order_id = 0', [$ids[1]]);
        $this->fixture->execute('DELETE FROM trophy_group_history WHERE title_history_id = ?', [$ids[1]]);

        $history = $this->describeHistory();

        $this->assertSame(['2026-01-03T00:00:00+00:00', '2026-01-01T00:00:00+00:00'], array_keys($history));
        $this->assertSame(
            [
                'title' => ['01.00', 'A race.', 'race.png'],
                'groups' => [],
                'trophies' => ['default:0' => ['Win → Come first', 'About Win', '10', 'Win.png']],
            ],
            array_first($history)
        );
    }

    public function testTheBaseGameComesBeforeTheAddOnsInTheirOrder(): void
    {
        foreach (['002', '001', '101', '201', '102'] as $number => $groupId) {
            $this->addGroup($groupId, "Group {$groupId}");
            $this->addTrophy($groupId, 20 - $number, "Trophy {$number}");
            $this->addTrophy($groupId, 10 - $number, "Trophy {$number}");
        }
        $this->record('2026-01-01 00:00:00');

        $version = array_first($this->describeHistory());

        $this->assertSame(
            ['default', '001', '002', '101', '102', '201'],
            array_map(strval(...), array_keys($version['groups']))
        );
        $this->assertSame(
            [
                'default:0', 'default:1', '001:9', '001:19', '002:10', '002:20', '101:8', '101:18', '102:6', '102:16',
                '201:7', '201:17',
            ],
            array_keys($version['trophies'])
        );
    }

    public function testVersionsOfTheSameSecondAreInTheOrderTheyWereSaved(): void
    {
        foreach (['01.00', '01.01', '01.02'] as $setVersion) {
            $this->fixture->execute('UPDATE trophy_title SET set_version = ?', [$setVersion]);
            $this->record('2026-01-01 00:00:00');
        }

        $this->assertSame(
            ['01.01 → 01.02', '01.00 → 01.01', 'new 01.00'],
            array_map(
                static fn (HistoryVersion $version): string => self::describe($version->setVersion),
                new GameHistory($this->database)->findVersions(42)
            )
        );
    }

    public function testOtherGamesAreLeftAlone(): void
    {
        $this->fixture->addGame('NPWR00002_00', ['id' => 43, 'set_version' => '02.00']);
        $this->fixture->insert(
            'trophy_group',
            ['np_communication_id' => 'NPWR00002_00', 'group_id' => 'default', 'name' => 'Boats']
        );
        $this->fixture->addTrophy('NPWR00002_00', 'default', 0, 'bronze', ['name' => 'Sink']);
        $this->fixture->addGame('NPWR00003_00', ['id' => 44]);
        $this->record('2026-01-01 00:00:00', 43);
        $this->record('2026-01-02 00:00:00');
        $this->record('2026-01-03 00:00:00', 43);

        $this->assertSame(
            [
                '2026-01-01T00:00:00+00:00' => [
                    'title' => ['new 02.00', 'new -', 'new -'],
                    'groups' => ['default' => ['new Boats', 'new -', 'new -']],
                    'trophies' => ['default:0' => ['new Sink', 'new -', 'new -', 'new -']],
                ],
            ],
            $this->describeHistory(43)
        );
        $history = $this->describeHistory();
        $this->assertSame(['2026-01-02T00:00:00+00:00'], array_keys($history));
        $this->assertSame(
            ['default' => ['new Race', 'new About Race', 'new Race.png']],
            array_first($history)['groups']
        );
        $this->assertSame(['default:0', 'default:1'], array_keys(array_first($history)['trophies']));
        $this->assertSame('new Win', array_first($history)['trophies']['default:0'][0]);
        $this->assertSame([], $this->describeHistory(44));
    }

    public function testATrophyHasTheStatusOfToday(): void
    {
        $this->record('2026-01-01 00:00:00');
        $this->fixture->setUnobtainable('NPWR00001_00', 1);

        $this->assertSame(
            [0 => false, 1 => true],
            array_map(
                static fn (HistoryTrophy $trophy): bool => $trophy->status->isUnobtainable(),
                new GameHistory($this->database)->findVersions(42)[0]->trophies
            )
        );
    }

    /**
     * A page that says that the game has no history would hide that something is wrong.
     */
    public function testAnErrorInTheDatabaseIsNotAnEmptyHistory(): void
    {
        $this->record('2026-01-01 00:00:00');

        foreach (['trophy_title_history', 'trophy_group_history', 'trophy_history'] as $table) {
            // Hides the real table from this connection.
            $this->database->exec("CREATE TEMPORARY TABLE {$table} (id INT)");
            $error = null;

            try {
                $this->describeHistory();
            } catch (PDOException $exception) {
                $error = $exception->getMessage();
            } finally {
                $this->database->exec("DROP TEMPORARY TABLE {$table}");
            }

            $this->assertStringContainsString('Unknown column', (string) $error);
        }
    }

    private function addGroup(string $groupId, string $name): void
    {
        $this->fixture->insert('trophy_group', [
            'np_communication_id' => 'NPWR00001_00',
            'group_id' => $groupId,
            'name' => $name,
            'detail' => "About {$name}",
            'icon_url' => "{$name}.png",
        ]);
    }

    private function addTrophy(string $groupId, int $orderId, string $name, ?int $target = null): void
    {
        $this->fixture->addTrophy('NPWR00001_00', $groupId, $orderId, 'bronze', [
            'name' => $name,
            'detail' => "About {$name}",
            'icon_url' => "{$name}.png",
            'progress_target_value' => $target,
        ]);
    }

    private function record(string $time, int $gameId = 42): int
    {
        $id = new TrophyHistoryRecorder($this->database)->recordByTitleId($gameId);
        $this->fixture->execute('UPDATE trophy_title_history SET discovered_at = ? WHERE id = ?', [$time, $id]);

        return $id;
    }

    /**
     * @return array<string, array<string, array<string>>> by the time of each version
     */
    private function describeHistory(int $gameId = 42): array
    {
        $history = [];

        foreach (new GameHistory($this->database)->findVersions($gameId) as $version) {
            $history[$version->discoveredAt->format(DATE_ATOM)] = [
                'title' => array_map(self::describe(...), [$version->setVersion, $version->detail, $version->icon]),
                'groups' => array_column(
                    array_map(
                        static fn (HistoryGroup $group): array => [
                            $group->id,
                            array_map(self::describe(...), [$group->name, $group->detail, $group->icon]),
                        ],
                        $version->groups
                    ),
                    1,
                    0
                ),
                'trophies' => array_column(
                    array_map(
                        static fn (HistoryTrophy $trophy): array => [
                            "{$trophy->groupId}:{$trophy->orderId}",
                            array_map(
                                self::describe(...),
                                [$trophy->name, $trophy->detail, $trophy->target, $trophy->icon]
                            ),
                        ],
                        $version->trophies
                    ),
                    1,
                    0
                ),
            ];
        }

        return $history;
    }

    private static function describe(HistoryValue $value): string
    {
        $current = $value->current ?? '-';

        return match (true) {
            $value->isNew => "new {$current}",
            $value->isChanged() => ($value->previous ?? '-') . " → {$current}",
            default => (string) $current,
        };
    }

    /**
     * @param array<string, array<string, mixed>> $version
     * @return array<string, array<string, mixed>>
     */
    private static function leaveOutWhatIsTheSame(array $version): array
    {
        $isChange = static fn (string $text): bool => str_contains($text, ' → ');
        $findChanges = static fn (array $texts): array => array_values(array_filter($texts, $isChange));

        return [
            'title' => $findChanges($version['title']),
            'groups' => array_map($findChanges, $version['groups']),
            'trophies' => array_map($findChanges, $version['trophies']),
        ];
    }
}
