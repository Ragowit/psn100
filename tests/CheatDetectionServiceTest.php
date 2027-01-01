<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatDetectionService;
use PSN100\CheatDetection\CheatFinding;

require_once __DIR__ . '/CheatTestCase.php';

final class CheatDetectionServiceTest extends CheatTestCase
{
    private CheatDetectionService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CheatDetectionService($this->database);
    }

    public function testUnobtainableRuleRespectsDateWindowAndEarnedFlag(): void
    {
        $this->addGame(10, 'NPWR00550_00', 'Planet Minigolf');
        $this->insertRule([
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR00550_00',
            'label' => 'Planet Minigolf',
            'order_id' => 4,
            'earned_from' => '2015-01-01 00:00:00',
            'earned_before' => '2020-01-01 00:00:00',
        ]);

        $this->addPlayer(1, 'InsideWindow');
        $this->addPlayer(2, 'BeforeWindow');
        $this->addPlayer(3, 'AtEndOfWindow');
        $this->addPlayer(4, 'NotEarned');
        $this->addPlayer(5, 'UnknownDate');
        $this->addProgress(1, 'NPWR00550_00', [4 => '2016-05-05 10:00:00']);
        $this->addProgress(2, 'NPWR00550_00', [4 => '2014-12-31 23:59:59']);
        $this->addProgress(3, 'NPWR00550_00', [4 => '2020-01-01 00:00:00']);
        $this->addProgress(4, 'NPWR00550_00', [4 => '2016-05-05 10:00:00'], isEarned: false);
        $this->addProgress(5, 'NPWR00550_00', [4 => null]);

        $findings = $this->service->detect();

        $this->assertSame(['InsideWindow'], $this->onlineIds($findings));
        $this->assertSame(10, $findings[0]->gameId);
        $this->assertSame('Planet Minigolf', $findings[0]->gameName);
        $this->assertSame('#4 at 2016-05-05 10:00:00', $findings[0]->describeEvidence());
    }

    public function testUnobtainableRuleWithoutDatesMatchesAnyEarnedTrophy(): void
    {
        $this->insertRule([
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Luftrausers',
            'order_id' => 2,
        ]);
        $this->addPlayer(1, 'Earned');
        $this->addPlayer(2, 'OtherTrophy');
        $this->addProgress(1, 'NPWR05066_00', [2 => null]);
        $this->addProgress(2, 'NPWR05066_00', [3 => '2020-01-01 00:00:00']);

        $findings = $this->service->detect();

        $this->assertSame(['Earned'], $this->onlineIds($findings));
        $this->assertSame(null, $findings[0]->gameId);
        $this->assertSame('Luftrausers', $findings[0]->gameName);
    }

    public function testTooFastRuleUsesAbsoluteDifference(): void
    {
        $this->insertRule([
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => 33,
            'second_order_id' => 34,
            'absolute_difference' => 1,
            'max_seconds' => 60,
        ]);
        $this->addPlayer(1, 'Fast');
        $this->addPlayer(2, 'FastReversed');
        $this->addPlayer(3, 'Slow');
        $this->addPlayer(4, 'OnlyOne');
        $this->addPlayer(5, 'SlowReversed');
        $this->addProgress(1, 'NPWR00481_00', [33 => '2020-01-01 10:00:00', 34 => '2020-01-01 10:00:30']);
        $this->addProgress(2, 'NPWR00481_00', [33 => '2020-01-01 10:00:30', 34 => '2020-01-01 10:00:00']);
        $this->addProgress(3, 'NPWR00481_00', [33 => '2020-01-01 10:00:00', 34 => '2020-01-01 10:01:01']);
        $this->addProgress(4, 'NPWR00481_00', [33 => '2020-01-01 10:00:00']);
        $this->addProgress(5, 'NPWR00481_00', [33 => '2020-01-01 10:01:01', 34 => '2020-01-01 10:00:00']);

        $findings = $this->service->detect();

        $this->assertSame(['Fast', 'FastReversed'], $this->onlineIds($findings));
        $this->assertSame('#33 at 2020-01-01 10:00:00, #34 at 2020-01-01 10:00:30', $findings[0]->describeEvidence());
    }

    public function testWrongOrderRuleUsesSignedDifference(): void
    {
        $this->insertRule([
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR01103_00',
            'label' => 'Resonance of Fate',
            'order_id' => 38,
            'second_order_id' => 48,
            'max_seconds' => 0,
        ]);
        $this->addPlayer(1, 'WrongOrder');
        $this->addPlayer(2, 'SameSecond');
        $this->addPlayer(3, 'RightOrder');
        $this->addProgress(1, 'NPWR01103_00', [38 => '2020-01-02 00:00:00', 48 => '2020-01-01 00:00:00']);
        $this->addProgress(2, 'NPWR01103_00', [38 => '2020-01-01 00:00:00', 48 => '2020-01-01 00:00:00']);
        $this->addProgress(3, 'NPWR01103_00', [38 => '2020-01-01 00:00:00', 48 => '2020-01-01 00:00:01']);

        $this->assertSame(['SameSecond', 'WrongOrder'], $this->onlineIds($this->service->detect()));
    }

    public function testMinimumSecondsRule(): void
    {
        $this->insertRule([
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR14318_00',
            'label' => 'Code Vein',
            'order_id' => 2,
            'second_order_id' => 39,
            'min_seconds' => 10,
        ]);
        $this->addPlayer(1, 'LateEnding');
        $this->addPlayer(2, 'SameMoment');
        $this->addProgress(1, 'NPWR14318_00', [2 => '2020-01-01 00:00:00', 39 => '2020-01-01 00:00:10']);
        $this->addProgress(2, 'NPWR14318_00', [2 => '2020-01-01 00:00:00', 39 => '2020-01-01 00:00:09']);

        $this->assertSame(['LateEnding'], $this->onlineIds($this->service->detect()));
    }

    public function testAfterMarkerRuleCountsTrophiesAtOrAfterMarker(): void
    {
        $this->insertRule([
            'rule_type' => 'after_marker',
            'np_communication_id' => 'NPWR00623_00',
            'label' => 'Terminator Salvation',
            'order_id' => 9,
            'min_count' => 3,
        ]);
        $this->addPlayer(1, 'ManyAfter');
        $this->addPlayer(2, 'FewAfter');
        $this->addProgress(1, 'NPWR00623_00', [
            1 => '2020-01-01 00:00:00',
            9 => '2020-01-02 00:00:00',
            2 => '2020-01-02 00:00:00',
            3 => '2020-01-03 00:00:00',
            4 => '2020-01-04 00:00:00',
        ]);
        $this->addProgress(2, 'NPWR00623_00', [
            1 => '2020-01-03 00:00:00',
            2 => '2020-01-01 00:00:00',
            3 => '2020-01-01 00:00:00',
            9 => '2020-01-02 00:00:00',
        ]);

        $findings = $this->service->detect();

        $this->assertSame(['ManyAfter'], $this->onlineIds($findings));
        $this->assertSame(3, $findings[0]->trophyCount);
    }

    public function testDetectForSingleAccountAndSkipsInactiveRules(): void
    {
        $this->insertRule([
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Luftrausers',
            'order_id' => 2,
        ]);
        $this->insertRule([
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Disabled',
            'order_id' => 3,
            'is_active' => 0,
        ]);
        $this->addPlayer(1, 'First');
        $this->addPlayer(2, 'Second');
        $this->addProgress(1, 'NPWR05066_00', [2 => '2020-01-01 00:00:00', 3 => '2020-01-01 00:00:00']);
        $this->addProgress(2, 'NPWR05066_00', [2 => '2020-01-01 00:00:00']);

        $findings = $this->service->detect(2);

        $this->assertSame(['Second'], $this->onlineIds($findings));
        $this->assertSame('Luftrausers', $findings[0]->rule->label);
        $this->assertCount(2, $this->service->detect());
    }

    /**
     * @param list<CheatFinding> $findings
     * @return list<string>
     */
    private function onlineIds(array $findings): array
    {
        $ids = array_map(static fn(CheatFinding $finding): string => $finding->onlineId, $findings);
        sort($ids);

        return $ids;
    }
}
