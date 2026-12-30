<?php

declare(strict_types=1);

use PSN100\Catalog\StoredTitle;
use PSN100\Merge\GameCopyPlan;
use PSN100\Merge\GameCopyPlanner;
use PSN100\Merge\MergeException;

require_once __DIR__ . '/TestCase.php';

final class GameCopyPlannerTest extends TestCase
{
    public function testAnIdenticalVersionChangesNothing(): void
    {
        $groups = ['default' => ['Platinum', 'First', 'Second'], '001' => ['Extra']];
        $plan = $this->plan($groups, $groups);

        $this->assertTrue($plan->update->isEmpty());
        $this->assertSame([0 => 0, 1 => 1, 2 => 2, 3 => 3], $plan->connections);
        $this->assertSame([], $plan->statuses);
    }

    public function testAVersionInAnotherOrderChangesNothing(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'Second', 'First'], '001' => ['Boat'], '002' => ['Car', 'Bus']],
            ['default' => ['Platinum', 'First', 'Second'], '001' => ['Bus', 'Car'], '002' => ['Boat']]
        );

        $this->assertSame([], $plan->update->trophies);
        $this->assertSame([0 => 0, 1 => 2, 2 => 1, 3 => 5, 4 => 4, 5 => 3], $plan->connections);
        // The groups are called what the child calls them.
        $this->assertSame(['001' => ['name' => 'Group 002'], '002' => ['name' => 'Group 001']], $plan->update->groups);
    }

    public function testAConnectionMattersMoreThanTheName(): void
    {
        $plan = $this->plan(
            ['default' => ['Platin', 'Erster', 'Zweiter']],
            ['default' => ['Platinum', 'Second', 'First']],
            [0 => 0, 1 => 2, 2 => 1]
        );

        $this->assertSame(['Platin', 'Zweiter', 'Erster'], array_column($plan->update->trophies, 'name'));
        $this->assertSame([0, 1, 2], array_keys($plan->update->trophies));
    }

    public function testANewTrophyKeepsItsNumberWhenItIsFree(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First'], '001' => ['Boat', 'Car']],
            ['default' => ['Platinum', 'First'], '001' => ['Boat']]
        );

        $this->assertSame([0 => 0, 1 => 1, 2 => 2, 3 => 3], $plan->connections);
        $this->assertSame([3], array_keys($plan->update->trophies));
        $this->assertSame('001', $plan->update->trophies[3]['group_id']);
        $this->assertSame('Car', $plan->update->trophies[3]['name']);
        $this->assertTrue($plan->update->isNewTrophy(3));
    }

    public function testANewTrophyComesLastWhenItsNumberIsTaken(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'New', 'First'], '001' => ['Boat']],
            ['default' => ['Platinum', 'First'], '001' => ['Boat', 'Car']]
        );

        $this->assertSame([0 => 0, 1 => 4, 2 => 1, 3 => 2], $plan->connections);
        $this->assertSame([4], array_keys($plan->update->trophies));
        $this->assertSame('default', $plan->update->trophies[4]['group_id']);
    }

    public function testANewGroupKeepsItsIdWhenItIsFree(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First'], '001' => ['Boat']],
            ['default' => ['Platinum', 'First']]
        );

        $this->assertSame(['001' => ['name' => 'Group 001', 'detail' => '', 'icon_url' => '']], $plan->update->groups);
        $this->assertSame('001', $plan->update->trophies[2]['group_id']);
    }

    public function testANewGroupGetsAnIdOfItsOwnWhenTheParentHasAnotherGroupThere(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First'], '001' => ['Boat'], '002' => ['Car']],
            ['default' => ['Platinum', 'First'], '001' => ['Car']]
        );

        $this->assertSame([0 => 0, 1 => 1, 2 => 4, 3 => 2], $plan->connections);
        $this->assertSame('101', $plan->update->trophies[4]['group_id']);
        $this->assertSame('Group 001', $plan->update->groups['101']['name']);
        $this->assertSame('Group 002', $plan->update->groups['001']['name']);
    }

    public function testAListThatIsAPartOfTheGameGetsItsOwnBlockOfGroups(): void
    {
        $plan = $this->plan(
            ['001' => ['Boat'], '002' => ['Car']],
            ['default' => ['Platinum', 'First'], '001' => ['Horse']]
        );

        $this->assertSame([0 => 3, 1 => 4], $plan->connections);
        $this->assertSame([101, 102], array_keys($plan->update->groups));
        $this->assertSame(['101', '102'], array_column($plan->update->trophies, 'group_id'));
    }

    public function testMoreGroupsInAPartOfTheGameFollowTheOnesThatAreThere(): void
    {
        $plan = $this->plan(
            ['001' => ['Boat'], '002' => ['Car']],
            ['default' => ['Platinum', 'First'], '001' => ['Horse'], '101' => ['Boat'], '201' => ['Bus']],
            [0 => 3]
        );

        $this->assertSame([0 => 3, 1 => 5], $plan->connections);
        $this->assertSame('102', $plan->update->trophies[5]['group_id']);
        $this->assertSame(['101' => ['name' => 'Group 001'], '102' => [
            'name' => 'Group 002',
            'detail' => '',
            'icon_url' => '',
        ]], $plan->update->groups);
    }

    public function testAMainListThatContainsAnAddOnIsStillTheMainList(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First', 'Second'], '001' => ['Boat', 'Car']],
            ['default' => ['Platinum', 'First', 'Second', 'Boat', 'Car']]
        );

        $this->assertSame([], $plan->update->groups);
        $this->assertSame([], $plan->update->trophies);
    }

    public function testTrophiesWithTheSameNameAndTextFollowTheOrder(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'Again', 'First', 'Again']],
            ['default' => ['Platinum', 'First', 'Again', 'Again']]
        );

        $this->assertSame([0 => 0, 1 => 2, 2 => 1, 3 => 3], $plan->connections);
    }

    public function testARenamedTrophyIsRecognizedByItsPicture(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First', ['name' => 'New name', 'detail' => 'New', 'icon_url' => 'a.png']]],
            ['default' => ['Platinum', ['name' => 'Old name', 'detail' => 'Old', 'icon_url' => 'a.png'], 'First']]
        );

        $this->assertSame([0 => 0, 1 => 2, 2 => 1], $plan->connections);
        $this->assertSame([1 => ['name' => 'New name', 'detail' => 'New']], $plan->update->trophies);
    }

    public function testAPictureThatSeveralTrophiesHaveTellsNothing(): void
    {
        $plan = $this->plan(
            ['default' => [
                'Platinum',
                ['name' => 'First', 'icon_url' => 'a.png'],
                ['name' => 'Third', 'icon_url' => 'a.png', 'detail' => 'Third'],
            ]],
            ['default' => [
                'Platinum',
                ['name' => 'First', 'icon_url' => 'a.png'],
                ['name' => 'Second', 'icon_url' => 'a.png', 'detail' => 'Second'],
            ]]
        );

        $this->assertSame([0 => 0, 1 => 1, 2 => 3], $plan->connections);
        $this->assertSame('Third', $plan->update->trophies[3]['name']);
    }

    public function testARenamedTrophyIsRecognizedByItsPlaceAndText(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', 'First', ['name' => 'New name', 'detail' => 'Win a race']]],
            ['default' => ['Platinum', 'First', ['name' => 'Old name', 'detail' => 'Win a race']]]
        );

        $this->assertSame([2 => ['name' => 'New name']], $plan->update->trophies);
    }

    public function testGroupsAreRecognizedByTheNamesOfTheirTrophies(): void
    {
        $detail = static fn (string $detail): \Closure => static fn (string $name): array => [
            'name' => $name,
            'detail' => $detail,
        ];
        $plan = $this->plan(
            ['default' => ['Platinum'], '001' => array_map($detail('One'), ['Boat', 'Car', 'Bus'])],
            ['default' => ['Platinum'], '005' => array_map($detail('Two'), ['Car', 'Boat', 'Bus'])]
        );

        $this->assertSame([0 => 0, 1 => 2, 2 => 1, 3 => 3], $plan->connections);
        $this->assertSame(['005' => ['name' => 'Group 001']], $plan->update->groups);
    }

    public function testAnotherGameIsNotCopied(): void
    {
        try {
            $this->plan(
                ['default' => ['Platinum', 'Boat', 'Car', 'Bus']],
                ['default' => ['Platinum', 'First', 'Second', 'Third']]
            );
        } catch (MergeException $exception) {
            $this->assertStringContainsString('Only 1 of the 4 trophies', $exception->getMessage());

            return;
        }

        $this->fail('The trophies of another game should not be copied.');
    }

    public function testATrophyFollowsTheStatusOfTheVersion(): void
    {
        $plan = $this->plan(
            ['default' => ['Platinum', ['name' => 'First', 'status' => 1], 'Second', ['name' => 'New', 'status' => 1]]],
            ['default' => ['Platinum', 'First', ['name' => 'Second', 'status' => 1]]]
        );

        $this->assertSame([1 => 1, 2 => 0, 3 => 1], $plan->statuses);
    }

    public function testTheIconAndTheSetVersionAreOnlyCopiedWhenTheyShouldBe(): void
    {
        $child = $this->title('NPWR00001_00', ['default' => ['Platinum']], [
            'detail' => 'New',
            'icon_url' => 'new.png',
            'set_version' => '02.00',
        ]);
        $parent = $this->title('MERGE_000002', ['default' => ['Platinum']], [
            'detail' => 'Old',
            'icon_url' => 'old.png',
            'set_version' => '01.00',
        ]);
        $planner = new GameCopyPlanner();

        $this->assertSame(
            ['detail' => 'New', 'icon_url' => 'new.png', 'set_version' => '02.00'],
            $planner->plan($child, $parent, [])->update->title
        );
        $this->assertSame(['detail' => 'New'], $planner->plan($child, $parent, [], false, false)->update->title);
    }

    /**
     * @param array<string, list<string|array<string, int|string>>> $childGroups the trophies by group id
     * @param array<string, list<string|array<string, int|string>>> $parentGroups
     * @param array<int, int> $connections
     */
    private function plan(array $childGroups, array $parentGroups, array $connections = []): GameCopyPlan
    {
        return (new GameCopyPlanner())->plan(
            $this->title('NPWR00001_00', $childGroups),
            $this->title('MERGE_000002', $parentGroups),
            $connections
        );
    }

    /**
     * @param array<string, list<string|array<string, int|string>>> $groups the trophies by group id: names, or columns
     * @param array<string, string> $columns
     */
    private function title(string $npCommunicationId, array $groups, array $columns = []): StoredTitle
    {
        $groupRows = [];
        $trophyRows = [];

        foreach ($groups as $groupId => $trophies) {
            $groupRows[$groupId] = ['name' => 'Group ' . $groupId, 'detail' => '', 'icon_url' => ''];

            foreach ($trophies as $trophy) {
                $trophy = is_array($trophy) ? $trophy : ['name' => $trophy];
                $trophyRows[] = [
                    'id' => 1000 + count($trophyRows),
                    'group_id' => (string) $groupId,
                    'hidden' => 0,
                    'type' => $trophy['name'] === 'Platinum' ? 'platinum' : 'bronze',
                    'name' => '',
                    'detail' => 'About ' . $trophy['name'],
                    'icon_url' => '',
                    'progress_target_value' => null,
                    'reward_name' => null,
                    'reward_image_url' => null,
                    'meta_id' => 1000 + count($trophyRows),
                    'status' => 0,
                    ...$trophy,
                ];
            }
        }

        return new StoredTitle($npCommunicationId, ['name' => 'Game', ...$columns], $groupRows, $trophyRows);
    }
}
