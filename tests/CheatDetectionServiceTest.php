<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatDetectionService;
use PSN100\CheatDetection\CheatFinding;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleQueryBuilder;
use PSN100\CheatDetection\CheatRuleType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';

final class CheatDetectionServiceTest extends TestCase
{
    private PDO $database;
    private CheatDetectionService $service;

    protected function setUp(): void
    {
        $this->database = CheatDetectionTestDatabase::create();
        $this->service = new CheatDetectionService($this->database);
    }

    public function testUnobtainableRuleRespectsDateWindowAndEarnedFlag(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::addGame($db, 10, 'NPWR00550_00', 'Planet Minigolf');
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR00550_00',
            'label' => 'Planet Minigolf',
            'order_id' => 4,
            'earned_from' => '2015-01-01 00:00:00',
            'earned_before' => '2020-01-01 00:00:00',
        ]);

        CheatDetectionTestDatabase::addPlayer($db, 1, 'InsideWindow');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'BeforeWindow');
        CheatDetectionTestDatabase::addPlayer($db, 3, 'AtEndOfWindow');
        CheatDetectionTestDatabase::addPlayer($db, 4, 'NotEarned');
        CheatDetectionTestDatabase::addPlayer($db, 5, 'UnknownDate');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR00550_00', [4 => '2016-05-05 10:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR00550_00', [4 => '2014-12-31 23:59:59']);
        CheatDetectionTestDatabase::addProgress($db, 3, 'NPWR00550_00', [4 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 4, 'NPWR00550_00', [4 => '2016-05-05 10:00:00'], earned: 0);
        CheatDetectionTestDatabase::addProgress($db, 5, 'NPWR00550_00', [4 => null]);

        $findings = $this->service->detect();

        $this->assertSame(['InsideWindow'], $this->onlineIds($findings));
        $this->assertSame(10, $findings[0]->gameId);
        $this->assertSame('Planet Minigolf', $findings[0]->gameName);
        $this->assertSame('#4 at 2016-05-05 10:00:00', $findings[0]->describeEvidence());
    }

    public function testUnobtainableRuleWithoutDatesMatchesAnyEarnedTrophy(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Luftrausers',
            'order_id' => 2,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'Earned');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'OtherTrophy');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR05066_00', [2 => null]);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR05066_00', [3 => '2020-01-01 00:00:00']);

        $findings = $this->service->detect();

        $this->assertSame(['Earned'], $this->onlineIds($findings));
        $this->assertSame(null, $findings[0]->gameId);
        $this->assertSame('Luftrausers', $findings[0]->gameName);
    }

    public function testTooFastRuleUsesAbsoluteDifference(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => 33,
            'second_order_id' => 34,
            'absolute_difference' => 1,
            'max_seconds' => 60,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'Fast');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'FastReversed');
        CheatDetectionTestDatabase::addPlayer($db, 3, 'Slow');
        CheatDetectionTestDatabase::addPlayer($db, 4, 'OnlyOne');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR00481_00', [33 => '2020-01-01 10:00:00', 34 => '2020-01-01 10:00:30']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR00481_00', [33 => '2020-01-01 10:00:30', 34 => '2020-01-01 10:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 3, 'NPWR00481_00', [33 => '2020-01-01 10:00:00', 34 => '2020-01-01 10:01:01']);
        CheatDetectionTestDatabase::addProgress($db, 4, 'NPWR00481_00', [33 => '2020-01-01 10:00:00']);

        $findings = $this->service->detect();

        $this->assertSame(['Fast', 'FastReversed'], $this->onlineIds($findings));
        $this->assertSame('#33 at 2020-01-01 10:00:00, #34 at 2020-01-01 10:00:30', $findings[0]->describeEvidence());
    }

    public function testWrongOrderRuleUsesSignedDifference(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR01103_00',
            'label' => 'Resonance of Fate',
            'order_id' => 38,
            'second_order_id' => 48,
            'max_seconds' => 0,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'WrongOrder');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'SameSecond');
        CheatDetectionTestDatabase::addPlayer($db, 3, 'RightOrder');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR01103_00', [38 => '2020-01-02 00:00:00', 48 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR01103_00', [38 => '2020-01-01 00:00:00', 48 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 3, 'NPWR01103_00', [38 => '2020-01-01 00:00:00', 48 => '2020-01-01 00:00:01']);

        $this->assertSame(['SameSecond', 'WrongOrder'], $this->onlineIds($this->service->detect()));
    }

    public function testMinimumSecondsRule(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'pair_timing',
            'np_communication_id' => 'NPWR14318_00',
            'label' => 'Code Vein',
            'order_id' => 2,
            'second_order_id' => 39,
            'min_seconds' => 10,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'LateEnding');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'SameMoment');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR14318_00', [2 => '2020-01-01 00:00:00', 39 => '2020-01-01 00:00:10']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR14318_00', [2 => '2020-01-01 00:00:00', 39 => '2020-01-01 00:00:09']);

        $this->assertSame(['LateEnding'], $this->onlineIds($this->service->detect()));
    }

    public function testAfterMarkerRuleCountsTrophiesAtOrAfterMarker(): void
    {
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'after_marker',
            'np_communication_id' => 'NPWR00623_00',
            'label' => 'Terminator Salvation',
            'order_id' => 9,
            'min_count' => 3,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'ManyAfter');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'FewAfter');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR00623_00', [
            1 => '2020-01-01 00:00:00',
            9 => '2020-01-02 00:00:00',
            2 => '2020-01-02 00:00:00',
            3 => '2020-01-03 00:00:00',
            4 => '2020-01-04 00:00:00',
        ]);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR00623_00', [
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
        $db = $this->database;
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Luftrausers',
            'order_id' => 2,
        ]);
        CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR05066_00',
            'label' => 'Disabled',
            'order_id' => 3,
            'is_active' => 0,
        ]);
        CheatDetectionTestDatabase::addPlayer($db, 1, 'First');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'Second');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR05066_00', [2 => '2020-01-01 00:00:00', 3 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR05066_00', [2 => '2020-01-01 00:00:00']);

        $findings = $this->service->detect(2);

        $this->assertSame(['Second'], $this->onlineIds($findings));
        $this->assertSame('Luftrausers', $findings[0]->rule->label);
        $this->assertCount(2, $this->service->detect());
    }

    public function testMysqlQueriesUseTimestampDiffAndPartitionFriendlyJoins(): void
    {
        $builder = new CheatRuleQueryBuilder('mysql');
        $rule = new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00481_00', 'FUEL', 33, 34, absoluteDifference: true, maxSeconds: 60);

        $query = $builder->build($rule, 42);

        $this->assertStringContainsString('ABS(TIMESTAMPDIFF(SECOND, first_trophy.earned_date, second_trophy.earned_date)) <= :max_seconds', $query->sql);
        $this->assertStringContainsString('first_trophy.account_id = ttp.account_id', $query->sql);
        $this->assertStringContainsString('ttp.np_communication_id = :np_communication_id', $query->sql);
        $this->assertStringContainsString('AND ttp.account_id = :account_id', $query->sql);
        $this->assertSame([42, PDO::PARAM_INT], $query->parameters[':account_id']);
        $this->assertSame(['NPWR00481_00', PDO::PARAM_STR], $query->parameters[':np_communication_id']);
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
