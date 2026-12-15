<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatDetectionDryRunService;
use PSN100\CheatDetection\CheatDetectionPlayerResult;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';
require_once __DIR__ . '/../wwwroot/classes/PlayerStatus.php';

final class CheatDetectionDryRunServiceTest extends TestCase
{
    public function testReportSplitsPlayersByRuleModeAndCurrentStatus(): void
    {
        $db = CheatDetectionTestDatabase::create();
        CheatDetectionTestDatabase::addGame($db, 1, 'NPWR00001_00', 'Auto Game');
        CheatDetectionTestDatabase::addGame($db, 2, 'NPWR00002_00', 'Review Game');
        $autoRuleId = CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'np_communication_id' => 'NPWR00001_00',
            'label' => 'Auto Game',
            'order_id' => 1,
        ]);
        $reviewRuleId = CheatDetectionTestDatabase::insertRule($db, [
            'rule_type' => 'unobtainable',
            'mode' => 'review',
            'np_communication_id' => 'NPWR00002_00',
            'label' => 'Review Game',
            'order_id' => 1,
        ]);

        CheatDetectionTestDatabase::addPlayer($db, 1, 'NewCheater');
        CheatDetectionTestDatabase::addPlayer($db, 2, 'Suspicious');
        CheatDetectionTestDatabase::addPlayer($db, 3, 'KnownCheater', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addPlayer($db, 4, 'ManualCheater', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addPlayer($db, 5, 'Clean');
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR00001_00', [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 1, 'NPWR00002_00', [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 2, 'NPWR00002_00', [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 3, 'NPWR00001_00', [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($db, 5, 'NPWR00001_00', [2 => '2020-01-01 00:00:00']);

        $report = new CheatDetectionDryRunService($db)->createReport();

        $this->assertCount(2, $report->rules);
        $this->assertSame(['NewCheater'], $this->names($report->wouldBeFlagged));
        $this->assertSame(['Auto Game', 'Review Game'], $report->wouldBeFlagged[0]->getGameNames());
        $this->assertSame(['Suspicious'], $this->names($report->needsReview));
        $this->assertSame(['KnownCheater'], $this->names($report->alreadyFlagged));
        $this->assertSame([['account_id' => 4, 'online_id' => 'ManualCheater']], $report->flaggedWithoutFinding);
        $this->assertSame(2, $report->matchCountByRuleId[$autoRuleId]);
        $this->assertSame(2, $report->matchCountByRuleId[$reviewRuleId]);
    }

    /**
     * @param list<CheatDetectionPlayerResult> $results
     * @return list<string>
     */
    private function names(array $results): array
    {
        return array_map(static fn(CheatDetectionPlayerResult $result): string => $result->onlineId, $results);
    }
}
