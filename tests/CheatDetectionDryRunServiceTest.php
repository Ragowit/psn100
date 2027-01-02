<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatDetectionDryRunService;
use PSN100\CheatDetection\CheatDetectionPlayerResult;
use PSN100\PlayerStatus;

require_once __DIR__ . '/CheatTestCase.php';
require_once __DIR__ . '/InterruptedPdo.php';

final class CheatDetectionDryRunServiceTest extends CheatTestCase
{
    public function testReportSplitsPlayersByRuleModeAndCurrentStatus(): void
    {
        $this->addGame(1, 'NPWR00001_00', 'Auto Game');
        $this->addGame(2, 'NPWR00002_00', 'Review Game');
        $autoRuleId = $this->insertRule([
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'np_communication_id' => 'NPWR00001_00',
            'label' => 'Auto Game',
            'order_id' => 1,
        ]);
        $reviewRuleId = $this->insertRule([
            'rule_type' => 'unobtainable',
            'mode' => 'review',
            'np_communication_id' => 'NPWR00002_00',
            'label' => 'Review Game',
            'order_id' => 1,
        ]);

        $this->addPlayer(1, 'NewCheater');
        $this->addPlayer(2, 'Suspicious');
        $this->addPlayer(3, 'KnownCheater', PlayerStatus::FLAGGED);
        $this->addPlayer(4, 'ManualCheater', PlayerStatus::FLAGGED);
        $this->addPlayer(5, 'Clean');
        $this->addProgress(1, 'NPWR00001_00', [1 => '2020-01-01 00:00:00']);
        $this->addProgress(1, 'NPWR00002_00', [1 => '2020-01-01 00:00:00']);
        $this->addProgress(2, 'NPWR00002_00', [1 => '2020-01-01 00:00:00']);
        $this->addProgress(3, 'NPWR00001_00', [1 => '2020-01-01 00:00:00']);
        $this->addProgress(5, 'NPWR00001_00', [2 => '2020-01-01 00:00:00']);

        $report = new CheatDetectionDryRunService($this->database)->createReport();

        $this->assertCount(2, $report->rules);
        $this->assertSame(['NewCheater'], $this->names($report->wouldBeFlagged));
        $this->assertSame(['Auto Game', 'Review Game'], array_column($report->wouldBeFlagged[0]->findings, 'gameName'));
        $this->assertSame(['Suspicious'], $this->names($report->needsReview));
        $this->assertSame(['KnownCheater'], $this->names($report->alreadyFlagged));
        $this->assertSame([['account_id' => 4, 'online_id' => 'ManualCheater']], $report->flaggedWithoutFinding);
        $this->assertSame(2, $report->matchCountByRuleId[$autoRuleId]);
        $this->assertSame(2, $report->matchCountByRuleId[$reviewRuleId]);
    }

    public function testNothingCanBeChangedWhileTheReportIsMade(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('SELECT', static fn () => $connection->exec('DELETE FROM player'));

        try {
            (void) new CheatDetectionDryRunService($connection)->createReport();
            $this->fail('Expected PDOException.');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('READ ONLY transaction', $exception->getMessage());
        }

        $this->assertFalse($connection->inTransaction());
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
