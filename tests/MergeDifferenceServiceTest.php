<?php

declare(strict_types=1);

use PSN100\Admin\MergeDifference;
use PSN100\Admin\MergeDifferenceService;
use PSN100\Admin\MergeDifferenceStep;
use PSN100\GameAvailabilityStatus;
use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\SplitOutcome;
use PSN100\Merge\VersionDifferenceFinder;

require_once __DIR__ . '/MergeTestCase.php';

final class MergeDifferenceServiceTest extends MergeTestCase
{
    private const string PSVITA = 'NPWR00006_00';
    private const array ADD_ON = ['Night Rider', 'Rain Dance'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->addGame(self::MERGED, ['default' => ['First Win', 'Collector']]);
    }

    public function testDescribesTheGameAndItsVersions(): void
    {
        $this->addVersion(self::PS4, '2026-12-02 10:00:00');
        $this->addVersion(self::PS5);
        $this->addAddOn(self::PS5, self::ADD_ON, '2026-12-03 10:00:00');
        $this->change('trophy_title', ['name' => 'Racer 4', 'platform' => 'PS4'], [
            'np_communication_id' => self::PS4,
        ]);
        $this->change('trophy_title_meta', ['region' => 'EU', 'owners' => 7], [
            'np_communication_id' => self::PS4,
        ]);
        $this->change('trophy_title_meta', ['status' => 3, 'owners' => 9], ['np_communication_id' => self::MERGED]);

        $game = $this->describe();

        $this->assertSame($this->gameId(self::MERGED), $game->gameId);
        $this->assertSame(['Racer', 'PS5', 9], [$game->name, $game->platform, $game->owners]);
        $this->assertSame(GameAvailabilityStatus::OBSOLETE, $game->status);
        $this->assertSame(2, $game->trophies->getTotal());
        $this->assertSame([[], null], [$game->unusedTrophies, $game->step]);

        [$ps4, $ps5] = $game->versions;
        $this->assertSame($this->gameId(self::PS4), $ps4->gameId);
        $this->assertSame(['Racer 4', 'PS4', 'EU', 7], [$ps4->name, $ps4->platform, $ps4->region, $ps4->owners]);
        $this->assertSame(2, $ps4->trophies->getTotal());
        $this->assertSame(null, $ps4->changedAt);
        $this->assertSame('2026-12-02T10:00:00+00:00', $ps4->verifiedAt?->format(DATE_ATOM));
        $this->assertSame([[], [], true], [$ps4->newTrophies, $ps4->missingTrophies, $ps4->lacksNewTrophies]);

        $this->assertSame(['Racer', null, 0], [$ps5->name, $ps5->region, $ps5->owners]);
        $this->assertSame(4, $ps5->trophies->getTotal());
        $this->assertSame('2026-12-03T10:00:00+00:00', $ps5->changedAt?->format(DATE_ATOM));
        $this->assertSame(null, $ps5->verifiedAt);
        $this->assertSame(
            [['Add-on' => self::ADD_ON], [], false],
            [$ps5->newTrophies, $ps5->missingTrophies, $ps5->lacksNewTrophies]
        );
    }

    public function testRescansAVersionUntilItHasBeenComparedAfterTheOthersChanged(): void
    {
        $this->addVersion(self::PS4);
        $this->addVersion(self::PS5, '2026-12-03 10:00:00');
        $this->addAddOn(self::PS5, self::ADD_ON, '2026-12-03 10:00:00');
        $this->assertSteps([MergeDifferenceStep::Rescan, null]);

        $this->change('trophy_title', ['verified_at' => '2026-12-03 09:59:59'], ['np_communication_id' => self::PS4]);
        $this->assertSteps([MergeDifferenceStep::Rescan, null]);

        $this->change('trophy_title', ['verified_at' => '2026-12-03 10:00:00'], ['np_communication_id' => self::PS4]);
        $this->addHistory(self::PS4, '2026-12-03 10:00:01');
        $this->assertSteps([MergeDifferenceStep::Split, null]);

        $this->addHistory(self::PS5, '2026-12-05 10:00:00');
        $this->assertSteps([MergeDifferenceStep::Rescan, null]);
    }

    public function testSplitsWhenAVersionNeverGotWhatTheMergedGameHas(): void
    {
        $this->addVersion(self::PS4, '2026-12-04 10:00:00');
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS5, addOn: self::ADD_ON);

        $game = $this->describe();

        $this->assertSteps([MergeDifferenceStep::Split, null], $game);
        $this->assertSame(null, $game->step);
        $this->assertSame(['Add-on' => self::ADD_ON], $game->versions[0]->missingTrophies);
        $this->assertFalse($game->versions[0]->lacksNewTrophies);
        $this->assertSame([SplitOutcome::VersionIsObsolete, null], array_column($game->versions, 'splitOutcome'));
    }

    public function testTakesOutTheOnlyCompleteVersionSoThatTheOthersStayTogether(): void
    {
        $this->addVersion(self::PS4, '2026-12-04 10:00:00');
        $this->addVersion(self::PS5, '2026-12-04 10:00:00');
        $this->addVersion(self::PSVITA, addOn: self::ADD_ON);
        $game = $this->describe();
        $this->assertSteps([null, null, MergeDifferenceStep::Split], $game);
        $this->assertSame([null, null, SplitOutcome::OthersAreObsolete], array_column($game->versions, 'splitOutcome'));

        // PS5 can have got the add-on too.
        $this->change('trophy_title', ['verified_at' => null], ['np_communication_id' => self::PS5]);
        $game = $this->describe();
        $this->assertSteps([null, MergeDifferenceStep::Rescan, null], $game);
        $this->assertSame([null, null, null], array_column($game->versions, 'splitOutcome'));

        $this->addAddOn(self::PS5, self::ADD_ON);
        $this->addVersion('NPWR00007_00', '2026-12-04 10:00:00');
        $game = $this->describe();
        $this->assertSteps([MergeDifferenceStep::Split, null, null, MergeDifferenceStep::Split], $game);
        $this->assertSame(
            [SplitOutcome::VersionIsObsolete, null, null, SplitOutcome::VersionIsObsolete],
            array_column($game->versions, 'splitOutcome')
        );
    }

    public function testCopiesWhenEveryVersionHasNewTrophies(): void
    {
        $this->addVersion(self::PS4);
        $this->addAddOn(self::PS4, self::ADD_ON);
        $this->addVersion(self::PS5);
        $this->addAddOn(self::PS5, self::ADD_ON);
        $this->assertSteps([MergeDifferenceStep::Copy, MergeDifferenceStep::Copy]);

        $this->addVersion(self::PSVITA);
        $this->assertSteps([null, null, MergeDifferenceStep::Rescan]);
    }

    public function testCopiesFromTheListThatHasTheNewTrophiesWhenAnAddOnHasItsOwn(): void
    {
        $this->addVersion(self::PS4);
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addGame(self::PSVITA, ['default' => [...self::ADD_ON, 'Snow Day']]);
        $this->connect(self::PSVITA, [0 => 2, 1 => 3]);

        $this->assertSteps([null, MergeDifferenceStep::Copy]);
    }

    public function testMergesAgainBeforeAnythingElse(): void
    {
        $this->addVersion(self::PS4);
        $this->addAddOn(self::PS4, self::ADD_ON);
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS5, addOn: self::ADD_ON);
        $this->addVersion(self::PSVITA);

        $game = $this->describe();

        $this->assertSteps([MergeDifferenceStep::MergeAgain, null, null], $game);
        $this->assertSame([MergeMethod::Order, null, null], array_column($game->versions, 'mergeMethod'));
        $this->assertSame([null, null, null], array_column($game->versions, 'splitOutcome'));
        $this->assertSame([false, false, false], array_column($game->versions, 'lacksNewTrophies'));
        $this->assertSame(['Add-on' => self::ADD_ON], $game->versions[0]->newTrophies);
        $this->assertSame(['Add-on' => self::ADD_ON], $game->versions[0]->missingTrophies);
    }

    public function testFindsTheMethodThatMergesTheNewTrophies(): void
    {
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS5);
        $this->addAddOn(self::PS5, array_reverse(self::ADD_ON));
        $this->assertSame(MergeMethod::Name, $this->describe()->versions[0]->mergeMethod);

        // In another language, but with the same pictures.
        $this->change('trophy', ['icon_url' => 'night.png'], ['name' => 'Night Rider']);
        $this->change('trophy', ['icon_url' => 'rain.png'], ['name' => 'Rain Dance']);
        $german = ['np_communication_id' => self::PS5];
        $this->change('trophy', ['name' => 'Regentanz', 'detail' => ''], ['order_id' => 2, ...$german]);
        $this->change('trophy', ['name' => 'Nachtfahrer', 'detail' => ''], ['order_id' => 3, ...$german]);
        $this->assertSame(MergeMethod::Icon, $this->describe()->versions[0]->mergeMethod);
    }

    public function testLetsAPersonCompareWhatNoMethodIsSureOf(): void
    {
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS4, addOn: self::ADD_ON);
        $this->addVersion(self::PS5, '2026-12-01 09:00:00');
        // Both have the name and text of a trophy that is connected already.
        $this->addAddOn(self::PS5, ['Collector', 'First Win'], '2026-11-30 10:00:00');
        $this->assertSteps([null, MergeDifferenceStep::Rescan]);

        $this->change('trophy_title', ['verified_at' => '2026-12-04 10:00:00'], ['np_communication_id' => self::PS5]);
        $game = $this->describe();

        $this->assertSteps([null, MergeDifferenceStep::Compare], $game);
        $this->assertSame([false, false], array_column($game->versions, 'lacksNewTrophies'));
        $this->assertSame(null, $game->versions[1]->mergeMethod);
        $this->assertSame(
            ['Add-on' => $this->describeWithIds(self::PS5, ['Collector', 'First Win'])],
            $game->versions[1]->newTrophies
        );
        $this->assertSame(
            ['Add-on' => $this->describeWithIds(self::MERGED, self::ADD_ON)],
            $game->versions[1]->missingTrophies
        );
    }

    public function testMergesAgainWhenTwoTrophiesWereMergedIntoTheSameOne(): void
    {
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS4, addOn: self::ADD_ON);
        $this->addVersion(self::PS5, addOn: self::ADD_ON);
        $this->connect(self::PS4, [3 => 2]);

        $game = $this->describe();

        $this->assertSteps([MergeDifferenceStep::MergeAgain, null], $game);
        $this->assertSame([MergeMethod::Order, null], array_column($game->versions, 'mergeMethod'));
        $this->assertSame(['Add-on' => ['Rain Dance']], $game->versions[0]->missingTrophies);
        $this->assertSame(['Add-on' => self::ADD_ON], $game->versions[0]->doubledTrophies);
        $this->assertSame([], $game->versions[1]->doubledTrophies);

        new GameMerger($this->database)->merge(
            $this->gameId(self::PS4),
            $this->gameId(self::MERGED),
            MergeMethod::Order
        );
        $this->assertSame([], new VersionDifferenceFinder($this->database)->find());
    }

    public function testLetsAPersonFindOutWhichOfTwoTrophiesIsTheMissingOne(): void
    {
        $this->addAddOn(self::MERGED, self::ADD_ON);
        $this->addVersion(self::PS4, '2026-12-04 10:00:00', ['Nachtfahrer', 'Regentanz']);
        $this->addVersion(self::PS5, addOn: self::ADD_ON);
        $this->connect(self::PS4, [3 => 2]);

        $game = $this->describe();

        $this->assertSteps([MergeDifferenceStep::Compare, null], $game);
        $this->assertSame(
            ['Add-on' => [$this->describeWithIds(self::MERGED, self::ADD_ON)[1]]],
            $game->versions[0]->missingTrophies
        );
        $this->assertSame(
            ['Add-on' => $this->describeWithIds(self::PS4, ['Nachtfahrer', 'Regentanz'])],
            $game->versions[0]->doubledTrophies
        );

        new GameMerger($this->database)->connectTrophies(
            $this->fixture->trophyId(self::MERGED, 3),
            [$this->fixture->trophyId(self::PS4, 3)]
        );
        $this->assertSame([], new VersionDifferenceFinder($this->database)->find());
    }

    public function testSaysNothingAboutTwoTrophiesInTheSameOneWhenNoneIsMissing(): void
    {
        $this->addAddOn(self::MERGED, ['Night Rider']);
        $this->addVersion(self::PS4, addOn: self::ADD_ON);
        $this->addVersion(self::PS5, '2026-12-04 10:00:00');
        $this->connect(self::PS4, [3 => 2]);

        $game = $this->describe();

        $this->assertSteps([null, MergeDifferenceStep::Split], $game);
        $this->assertSame([[], []], array_column($game->versions, 'doubledTrophies'));

        // But one of them can be the one that is new in the other version.
        $this->addAddOn(self::PS5, self::ADD_ON);
        $this->connect(self::PS5, [2 => 2]);
        $this->assertSteps([null, MergeDifferenceStep::Copy]);
    }

    public function testClonesAgainWhenTheMergedGameHasTheSameTrophiesTwice(): void
    {
        $this->addAddOn(self::MERGED, [...self::ADD_ON, ...self::ADD_ON]);
        $this->addVersion(self::PS4, addOn: self::ADD_ON);
        $this->addVersion(self::PS5, addOn: self::ADD_ON);
        $this->addVersion(self::PSVITA, addOn: self::ADD_ON);
        $this->connect(self::PS4, [2 => 4, 3 => 5]);
        // Only the picture tells that it is the same as the first one, and only the text for the next one.
        $this->change('trophy', ['icon_url' => 'night.png'], ['np_communication_id' => self::MERGED, 'order_id' => 2]);
        $this->change('trophy', ['name' => 'Nachtfahrer', 'detail' => '', 'icon_url' => 'night.png'], [
            'np_communication_id' => self::MERGED,
            'order_id' => 4,
        ]);
        $this->change('trophy', ['name' => 'Regentanz'], ['np_communication_id' => self::MERGED, 'order_id' => 5]);

        $game = $this->describe();

        $this->assertSame(MergeDifferenceStep::CloneAgain, $game->step);
        $this->assertSame([[], ['Add-on' => self::ADD_ON]], [$game->unusedTrophies, $game->duplicateTrophies]);
        $this->assertSteps([null, null, null], $game);

        // What is new has to be merged first.
        $this->fixture->addTrophy(self::PSVITA, '001', 4, 'silver');
        $game = $this->describe();
        $this->assertSame([null, []], [$game->step, $game->duplicateTrophies]);
        $this->assertSteps([null, null, MergeDifferenceStep::Rescan], $game);
    }

    public function testLetsAPersonDecideWhichListIsTheBetterOneWhenNoneHasEverything(): void
    {
        $this->addAddOn(self::MERGED, [...self::ADD_ON, 'Boat', 'Car']);
        $this->addVersion(self::PS4, '2026-12-04 10:00:00', self::ADD_ON);
        $this->addVersion(self::PS5, '2026-12-04 10:00:00', ['Boat', 'Car']);
        $this->connect(self::PS5, [2 => 4, 3 => 5]);

        $game = $this->describe();

        $this->assertSame([null, []], [$game->step, $game->duplicateTrophies]);
        $this->assertSteps([MergeDifferenceStep::Split, MergeDifferenceStep::Split], $game);
        $this->assertSame([null, null], array_column($game->versions, 'splitOutcome'));
    }

    public function testNamesTheTrophiesThatNoVersionHas(): void
    {
        $this->addVersion(self::PS4);
        $this->addAddOn(self::MERGED, self::ADD_ON);

        $game = $this->describe();

        $this->assertSame([['Add-on' => self::ADD_ON], []], [$game->unusedTrophies, $game->duplicateTrophies]);
        $this->assertSame(MergeDifferenceStep::CloneAgain, $game->step);
        $this->assertSteps([null], $game);

        // A version has them now.
        $this->addAddOn(self::PS4, self::ADD_ON);
        $game = $this->describe();
        $this->assertSame(null, $game->step);
        $this->assertSteps([MergeDifferenceStep::MergeAgain], $game);

        // Or it has others.
        $this->change('trophy', ['name' => 'Boat', 'detail' => ''], ['np_communication_id' => self::PS4, 'order_id' => 2]);
        $this->change('trophy', ['name' => 'Car', 'detail' => ''], ['np_communication_id' => self::PS4, 'order_id' => 3]);
        $game = $this->describe();
        $this->assertSame(null, $game->step);
        $this->assertSteps([MergeDifferenceStep::Compare], $game);
    }

    public function testDescribesNothingWhenThereIsNoDifference(): void
    {
        $this->assertSame([], new MergeDifferenceService($this->database)->describe([]));
    }

    private function describe(): MergeDifference
    {
        $games = new MergeDifferenceService($this->database)->describe(
            new VersionDifferenceFinder($this->database)->find()
        );
        $this->assertCount(1, $games);

        return $games[0];
    }

    /**
     * @param list<MergeDifferenceStep|null> $expected
     */
    private function assertSteps(array $expected, ?MergeDifference $game = null): void
    {
        $this->assertSame($expected, array_column(($game ?? $this->describe())->versions, 'step'));
    }

    /**
     * @param list<string> $names of the trophies in the add-on
     * @return list<string>
     */
    private function describeWithIds(string $npCommunicationId, array $names): array
    {
        return array_map(
            fn (int $index, string $name): string => sprintf(
                '%s (trophy %d)',
                $name,
                $this->fixture->trophyId($npCommunicationId, 2 + $index)
            ),
            array_keys($names),
            $names
        );
    }

    /**
     * @param array<int, int> $connections the order ids of the merged game's trophies by those of the version
     */
    private function connect(string $npCommunicationId, array $connections): void
    {
        foreach ($connections as $orderId => $parentOrderId) {
            $this->fixture->execute(
                'INSERT INTO trophy_merge (
                    child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
                ) VALUES (?, ?, ?, ?) AS new
                ON DUPLICATE KEY UPDATE parent_order_id = new.parent_order_id',
                [$npCommunicationId, $orderId, self::MERGED, $parentOrderId]
            );
        }
    }

    /**
     * @param list<string> $addOn what it had already when it was merged
     */
    private function addVersion(string $npCommunicationId, ?string $verifiedAt = null, array $addOn = []): void
    {
        $this->addGame($npCommunicationId, ['default' => ['First Win', 'Collector']]);
        $this->change('trophy_title', ['verified_at' => $verifiedAt], ['np_communication_id' => $npCommunicationId]);

        if ($addOn !== []) {
            $this->addAddOn($npCommunicationId, $addOn);
        }

        $this->fixture->addMerge($npCommunicationId, self::MERGED);
    }

    /**
     * @param list<string> $names
     */
    private function addAddOn(string $npCommunicationId, array $names, string $changedAt = '2026-12-01 10:00:00'): void
    {
        $this->fixture->execute(
            "INSERT INTO trophy_group (np_communication_id, group_id, name, detail, icon_url)
            VALUES (?, '001', 'Add-on', '', '')",
            [$npCommunicationId]
        );

        foreach ($names as $index => $name) {
            $this->fixture->addTrophy($npCommunicationId, '001', 2 + $index, 'silver');
            $this->change('trophy', ['name' => $name, 'detail' => "About {$name}"], [
                'np_communication_id' => $npCommunicationId,
                'order_id' => 2 + $index,
            ]);
        }

        new PSN100\TrophyCalculator($this->database)->recalculateTitle($npCommunicationId);
        $this->addHistory($npCommunicationId, $changedAt);
    }

    private function addHistory(string $npCommunicationId, string $discoveredAt): void
    {
        $this->fixture->execute(
            'INSERT INTO trophy_title_history (trophy_title_id, discovered_at) VALUES (?, ?)',
            [$this->gameId($npCommunicationId), $discoveredAt]
        );
    }
}
