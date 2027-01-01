<?php

declare(strict_types=1);

use PSN100\Merge\VersionDifferenceFinder;

require_once __DIR__ . '/MergeTestCase.php';

final class VersionDifferenceFinderTest extends MergeTestCase
{
    private const string OTHER_PS5 = 'NPWR00006_00';

    private VersionDifferenceFinder $finder;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->finder = new VersionDifferenceFinder($this->database);
    }

    public function testLeavesOutTheGamesWhereEveryVersionHasEveryTrophy(): void
    {
        $this->addMergedGame(self::MERGED, self::PS4, self::PS5);
        $this->addGame(self::OTHER_MERGED, ['default' => ['Was reset']]);
        $this->addGame(self::OTHER_PS5, ['default' => ['Was never merged']]);

        $this->assertSame([], $this->finder->find());
        $this->assertSame(0, $this->finder->countGamesWithNewTrophies());
    }

    public function testFindsTheNewTrophiesOfAVersion(): void
    {
        $this->addMergedGame(self::MERGED, self::PS4, self::PS5);
        $this->fixture->addTrophy(self::PS5, 'default', 2, 'gold');
        $newTrophyId = $this->fixture->trophyId(self::PS5, 2);

        $comparisons = $this->finder->find();

        $this->assertSame([self::MERGED], array_keys($comparisons));
        $this->assertSame([self::PS4, self::PS5], array_keys($comparisons[self::MERGED]->versions));
        $this->assertSame([$newTrophyId], $comparisons[self::MERGED]->versions[self::PS5]->newTrophies);
        $this->assertSame([$newTrophyId], $comparisons[self::MERGED]->findTrophies());
        $this->assertSame(1, $this->finder->countGamesWithNewTrophies());
    }

    public function testFindsWhatAVersionLacks(): void
    {
        $this->addMergedGame(self::MERGED, self::PS4, self::PS5);
        // The same number of trophies as in the merged game, but two of them are the same there.
        $this->change('trophy_merge', ['parent_order_id' => 0], [
            'child_np_communication_id' => self::PS4,
            'child_order_id' => 1,
        ]);

        $comparisons = $this->finder->find();

        $this->assertSame([self::MERGED], array_keys($comparisons));
        $this->assertSame(
            [$this->fixture->trophyId(self::MERGED, 1)],
            $comparisons[self::MERGED]->versions[self::PS4]->missingTrophies
        );
        $this->assertSame(0, $this->finder->countGamesWithNewTrophies());
    }

    public function testLeavesOutAGameWhoseAddOnHasAListOfItsOwn(): void
    {
        $this->addMergedGame(self::MERGED, self::PS5);
        $this->fixture->addTrophy(self::MERGED, 'default', 2, 'gold');
        $this->assertSame([self::MERGED], array_keys($this->finder->find()));

        $this->addGame(self::OTHER_PS5, ['default' => ['Add-on']]);
        $this->fixture->execute(
            'INSERT INTO trophy_merge (
                child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
            ) VALUES (?, 0, ?, 2)',
            [self::OTHER_PS5, self::MERGED]
        );
        $this->assertSame([], $this->finder->find());
    }

    public function testFindsMoreGamesThanItLoadsAtATime(): void
    {
        $this->database->exec(
            "INSERT INTO trophy (np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url)
            WITH RECURSIVE game (number) AS (SELECT 1 UNION ALL SELECT number + 1 FROM game WHERE number < 201)
            SELECT CONCAT(list.prefix, LPAD(game.number, 6, '0')), 'default', list.order_id, 0, 'bronze', '', '', ''
            FROM game
            JOIN (VALUES ROW('MERGE_', 0), ROW('NPWR_', 0), ROW('NPWR_', 1)) AS list (prefix, order_id)"
        );
        $this->database->exec(
            "INSERT INTO trophy_merge (
                child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
            )
            SELECT REPLACE(np_communication_id, 'MERGE', 'NPWR'), 0, np_communication_id, 0
            FROM trophy
            WHERE np_communication_id LIKE 'MERGE%'"
        );

        $this->assertCount(201, $this->finder->find());
        $this->assertSame(201, $this->finder->countGamesWithNewTrophies());
    }

    public function testBeginsWithTheGameThatHasTheNewestTrophies(): void
    {
        $this->addMergedGame(self::MERGED, self::PS4);
        $this->addMergedGame(self::OTHER_MERGED, self::PS5, self::OTHER_PS5);
        $this->fixture->addTrophy(self::PS4, 'default', 2, 'gold');
        $this->fixture->addTrophy(self::PS5, 'default', 2, 'gold');
        $this->assertSame([self::OTHER_MERGED, self::MERGED], array_keys($this->finder->find()));

        $this->fixture->addTrophy(self::MERGED, 'default', 2, 'gold');
        $this->assertSame([self::MERGED, self::OTHER_MERGED], array_keys($this->finder->find()));

        // Counted once, no matter how many versions have new trophies.
        $this->fixture->addTrophy(self::OTHER_PS5, 'default', 2, 'gold');
        $this->assertSame(2, $this->finder->countGamesWithNewTrophies());
    }

    private function addMergedGame(string $merged, string ...$versions): void
    {
        $this->addGame($merged, ['default' => ['First', 'Second']]);

        foreach ($versions as $version) {
            $this->addGame($version, ['default' => ['First', 'Second']]);
            $this->fixture->addMerge($version, $merged);
        }
    }
}
