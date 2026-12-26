<?php

declare(strict_types=1);

use PSN100\Admin\CheaterService;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\CheatDetection\PlayerCheatFlagRepository;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';

final class CheatFlagServiceTest extends TestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string OTHER_GAME = 'NPWR00002_00';

    private PDO $database;
    private CheatFlagService $service;
    private CheatRuleRepository $rules;

    protected function setUp(): void
    {
        $this->database = CheatDetectionTestDatabase::create();
        $this->service = new CheatFlagService($this->database, new Psn100Logger($this->database));
        $this->rules = new CheatRuleRepository($this->database);
        CheatDetectionTestDatabase::addGame($this->database, 1, self::GAME, 'Game One');
        CheatDetectionTestDatabase::addGame($this->database, 2, self::OTHER_GAME, 'Game Two');
    }

    public function testApplyRuleFlagsAutoMatchesAndStoresFindings(): void
    {
        $autoRule = $this->addRule(self::GAME, 1, 'auto');
        $reviewRule = $this->addRule(self::OTHER_GAME, 1, 'review');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'AutoMatch');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'ReviewMatch');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);

        $this->assertSame(['AutoMatch'], $this->service->applyRule($autoRule));
        $this->assertSame([], $this->service->applyRule($reviewRule));
        // Running again does not flag anyone twice.
        $this->assertSame([], $this->service->applyRule($autoRule));

        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(2));
        $this->assertSame([$autoRule->id => 1, $reviewRule->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertStringContainsString('flagged AutoMatch (1) by rule #' . $autoRule->id, $this->logMessages());
    }

    public function testApplyRuleKeepsTheRecordOfADeletedCheater(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Cheater');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyRule($rule);
        $this->database->exec('DELETE FROM player');
        $this->database->exec('DELETE FROM trophy_earned');

        $this->service->applyAllRules();
        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());

        $this->service->deactivateRule($rule);
        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testCheckPlayerReplacesFindingsAndFlags(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Scanned');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'Other');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::GAME, [1 => '2020-01-01 00:00:00']);

        $this->assertTrue($this->service->checkPlayer(1));
        $this->assertFalse($this->service->checkPlayer(1));

        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(2), 'Only the scanned player is checked.');
        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testDeactivateRuleUnflagsOnlyPlayersThatRuleAloneFlagged(): void
    {
        $ruleA = $this->addRule(self::GAME, 1, 'auto');
        $ruleB = $this->addRule(self::OTHER_GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'OnlyRuleA');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'BothRules');
        CheatDetectionTestDatabase::addPlayer($this->database, 3, 'ManualAndRuleA');
        foreach ([1, 2, 3] as $accountId) {
            CheatDetectionTestDatabase::addProgress($this->database, $accountId, self::GAME, [1 => '2020-01-01 00:00:00']);
        }
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);
        new CheaterService($this->database)->markPlayerAsCheater('ManualAndRuleA');
        $this->service->applyAllRules();

        $this->assertSame(
            [['account_id' => 1, 'online_id' => 'OnlyRuleA']],
            $this->service->previewRelease($ruleA)
        );

        $this->assertSame(['OnlyRuleA'], $this->service->deactivateRule($ruleA));

        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(2));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(3));
        $this->assertFalse((bool) $this->rules->findById($ruleA->id)?->isActive);
        $this->assertSame([$ruleB->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertSame(['OnlyRuleA'], $this->database->query('SELECT online_id FROM player_queue')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertStringContainsString('unflagged OnlyRuleA (1)', $this->logMessages());
    }

    public function testReviewRuleDoesNotKeepPlayerFlaggedWhenAutoRuleIsTurnedOff(): void
    {
        $autoRule = $this->addRule(self::GAME, 1, 'auto');
        $this->addRule(self::OTHER_GAME, 1, 'review');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyAllRules();

        $this->assertSame(['Player'], $this->service->deactivateRule($autoRule));
    }

    public function testChangeModeReleasesAndFlags(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyRule($rule);

        $toReview = $this->service->changeMode($rule, CheatRuleMode::REVIEW);
        $this->assertSame(['flagged' => [], 'unflagged' => ['Player']], $toReview);
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));

        $reviewRule = $this->rules->findById($rule->id);
        $this->assertSame(CheatRuleMode::REVIEW, $reviewRule?->mode);

        $toAuto = $this->service->changeMode($reviewRule, CheatRuleMode::AUTO);
        $this->assertSame(['flagged' => ['Player'], 'unflagged' => []], $toAuto);
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
    }

    public function testActivateRuleAppliesItAgain(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyRule($rule);
        $this->service->deactivateRule($rule);

        $this->assertSame(['Player'], $this->service->activateRule($rule));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
    }

    public function testApplyRuleRejectsInactiveRule(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        $this->service->deactivateRule($rule);

        try {
            $this->service->applyRule($this->rules->findById($rule->id) ?? $rule);
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            // expected
        }
    }

    public function testBackfillMarksUnexplainedFlaggedPlayersAsManual(): void
    {
        $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'RuleMatch');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'FlaggedLongAgo', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addPlayer($this->database, 3, 'FlaggedAndMatched', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addPlayer($this->database, 4, 'Clean');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 3, self::GAME, [1 => '2020-01-01 00:00:00']);

        $result = $this->service->backfill();

        $this->assertSame(['flagged' => ['RuleMatch'], 'manual' => 1], $result);
        $this->assertSame(
            [2],
            array_map('intval', $this->database->query('SELECT account_id FROM player_cheat_manual_flag')->fetchAll(PDO::FETCH_COLUMN))
        );
        $this->assertSame(['flagged' => [], 'manual' => 0], $this->service->backfill(), 'Backfill can run again safely.');
    }

    public function testBackfillProtectsFlaggedPlayersThatOnlyMatchReviewRules(): void
    {
        $reviewRule = $this->addRule(self::GAME, 1, 'review');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'OldManualFlag', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);

        $this->assertSame(['flagged' => [], 'manual' => 1], $this->service->backfill());
        $this->assertSame([], $this->service->previewRelease($reviewRule));
        $this->assertSame([], $this->service->deactivateRule($reviewRule));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
    }

    public function testFlaggedPlayersKeepTheirFindingWhenTheDataStopsMatching(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Flagged');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'ReviewOnly');
        $reviewRule = $this->addRule(self::OTHER_GAME, 1, 'review');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyAllRules();

        // The game disappears from both players' data (e.g. removed by Sony).
        $this->database->exec('DELETE FROM trophy_earned');
        $this->database->exec('DELETE FROM trophy_title_player');
        $this->service->checkPlayer(1);
        $this->service->checkPlayer(2);
        $this->service->applyRule($rule);
        $this->service->applyRule($reviewRule);

        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertSame(['Flagged'], $this->service->deactivateRule($rule));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
    }

    public function testRuleTurnedOffWhileRunningFlagsNobody(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);

        // An admin turns the rule off after a run already loaded it as active.
        $this->service->deactivateRule($rule);

        $this->assertSame([], $this->service->applyRule($rule));
        $this->assertFalse($this->service->checkPlayer(1));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testRuleSetToReviewWhileRunningOnlyRecordsFindings(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);

        $this->service->changeMode($rule, CheatRuleMode::REVIEW);

        $this->assertSame([], $this->service->applyRule($rule));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testOutdatedReviewFindingDoesNotKeepPlayerFlaggedAfterPromotion(): void
    {
        $reviewRule = $this->addRule(self::GAME, 1, 'review');
        $autoRule = $this->addRule(self::OTHER_GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyAllRules();

        // The review rule stops matching, then gets promoted to auto.
        $this->database->exec(
            "DELETE FROM trophy_earned WHERE trophy_id IN (SELECT id FROM trophy WHERE np_communication_id = '"
            . self::GAME . "')"
        );
        $this->service->changeMode($reviewRule, CheatRuleMode::AUTO);

        $this->assertSame([$autoRule->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertSame(['Player'], $this->service->deactivateRule($autoRule));
    }

    public function testReviewFindingsOfFlaggedPlayersAreReplaced(): void
    {
        $reviewRule = $this->addRule(self::GAME, 1, 'review');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyRule($reviewRule);
        $this->assertSame([$reviewRule->id => 1], new CheatFindingRepository($this->database)->countByRule());

        $this->database->exec('DELETE FROM trophy_earned');
        $this->service->checkPlayer(1);

        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testSecondPromotionWithStaleRuleKeepsFlagProvenance(): void
    {
        $reviewRule = $this->addRule(self::GAME, 1, 'review');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);

        $this->assertSame(['flagged' => ['Player'], 'unflagged' => []], $this->service->changeMode($reviewRule, CheatRuleMode::AUTO));
        $this->database->exec('DELETE FROM trophy_earned');
        // A second admin request still holds the rule as it was before promotion.
        $this->assertSame(['flagged' => [], 'unflagged' => []], $this->service->changeMode($reviewRule, CheatRuleMode::AUTO));

        $this->assertSame([$reviewRule->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertSame(['Player'], $this->service->deactivateRule($reviewRule));
    }

    public function testUnflagNeverReleasesAManuallyFlaggedPlayer(): void
    {
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Manual');
        new CheaterService($this->database)->markPlayerAsCheater('Manual');

        // Even when a release decision was made before the manual flag existed.
        $this->assertFalse(new PlayerCheatFlagRepository($this->database)->unflag(1, 'Manual'));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
    }

    public function testUpdateRuleKeepsStillMatchingPlayersFlaggedWithoutARescan(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'StillMatches');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'NoLongerMatches');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-06-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::GAME, [1 => '2019-06-01 00:00:00']);
        $this->service->applyRule($rule);

        $edited = new CheatRule(
            id: $rule->id,
            type: $rule->type,
            mode: CheatRuleMode::REVIEW,
            isActive: $rule->isActive,
            npCommunicationId: self::GAME,
            label: 'Game One (from 2020)',
            orderId: 1,
            earnedFrom: new DateTimeImmutable('2020-01-01 00:00:00'),
        );

        $this->assertSame(
            ['flagged' => [], 'unflagged' => ['NoLongerMatches']],
            $this->service->updateRule($edited)
        );

        $stored = $this->rules->findById($rule->id);
        $this->assertSame(CheatRuleMode::AUTO, $stored?->mode, 'Mode is kept from the stored rule.');
        $this->assertSame('2020-01-01 00:00:00', $stored?->earnedFrom?->format('Y-m-d H:i:s'));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(2));
        $this->assertSame(['NoLongerMatches'], $this->database->query('SELECT online_id FROM player_queue')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertStringContainsString('rule #' . $rule->id . ' (Game One (from 2020)) edited', $this->logMessages());
    }

    public function testRunWithRuleLoadedBeforeAnEditFlagsNobody(): void
    {
        $stale = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'OldMatch');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2019-06-01 00:00:00']);
        $this->service->applyRule($stale);

        $this->service->updateRule(new CheatRule(
            id: $stale->id,
            type: $stale->type,
            mode: $stale->mode,
            isActive: true,
            npCommunicationId: self::GAME,
            label: 'Game One (from 2020)',
            orderId: 1,
            earnedFrom: new DateTimeImmutable('2020-01-01 00:00:00'),
        ));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));

        // A re-run or scan that loaded the rule before the edit must not write its findings.
        $this->assertSame([], $this->service->applyRule($stale));
        $this->assertFalse($this->service->checkPlayer(1));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testUpdateInactiveRuleOnlySavesIt(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [2 => '2020-01-01 00:00:00']);
        $this->service->deactivateRule($rule);
        $inactive = $this->rules->findById($rule->id) ?? $rule;

        $edited = new CheatRule(
            id: $rule->id,
            type: $rule->type,
            mode: $inactive->mode,
            isActive: false,
            npCommunicationId: self::GAME,
            label: 'Moved',
            orderId: 2,
        );

        $this->assertSame(['flagged' => [], 'unflagged' => []], $this->service->updateRule($edited));
        $this->assertSame(2, $this->rules->findById($rule->id)?->orderId);
        $this->assertFalse((bool) $this->rules->findById($rule->id)?->isActive);
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testEditLoadedWhileOffKeepsFindingsWhenTheRuleWasTurnedOnMeanwhile(): void
    {
        $rule = $this->addRule(self::GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->deactivateRule($rule);
        $loadedWhileOff = $this->rules->findById($rule->id) ?? $rule;

        // Another admin turns the rule on before the edit is saved.
        $this->assertSame(['Player'], $this->service->activateRule($loadedWhileOff));

        $edited = new CheatRule(
            id: $rule->id,
            type: $rule->type,
            mode: $loadedWhileOff->mode,
            isActive: false,
            npCommunicationId: self::GAME,
            label: 'New label',
            orderId: 1,
        );

        $this->assertSame(['flagged' => [], 'unflagged' => []], $this->service->updateRule($edited));
        $this->assertTrue((bool) $this->rules->findById($rule->id)?->isActive);
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
        $this->assertSame([$rule->id => 1], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testDeleteRuleReleasesPlayersAndRemovesTheRule(): void
    {
        $ruleA = $this->addRule(self::GAME, 1, 'auto');
        $ruleB = $this->addRule(self::OTHER_GAME, 1, 'auto');
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'OnlyRuleA');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'BothRules');
        CheatDetectionTestDatabase::addProgress($this->database, 1, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::GAME, [1 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, self::OTHER_GAME, [1 => '2020-01-01 00:00:00']);
        $this->service->applyAllRules();

        $this->assertSame(['OnlyRuleA'], $this->service->deleteRule($ruleA));
        $this->assertSame([], $this->service->deleteRule($ruleA), 'Deleting twice is harmless.');

        $this->assertSame(null, $this->rules->findById($ruleA->id));
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(2));
        $this->assertSame([$ruleB->id => 1], new CheatFindingRepository($this->database)->countByRule());
        $this->assertStringContainsString('rule #' . $ruleA->id . ' (' . self::GAME . ') deleted', $this->logMessages());
    }

    public function testCheaterServiceFlagsByHandAndRejectsUnknownPlayers(): void
    {
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Manual');
        $cheaterService = new CheaterService($this->database);

        $cheaterService->markPlayerAsCheater('Manual');
        $cheaterService->markPlayerAsCheater('Manual');

        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));
        $this->assertSame(1, (int) $this->database->query('SELECT COUNT(*) FROM player_cheat_manual_flag')->fetchColumn());

        try {
            $cheaterService->markPlayerAsCheater('Nobody');
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Player not found.', $exception->getMessage());
        }
    }

    private function addRule(string $npCommunicationId, int $orderId, string $mode): CheatRule
    {
        $id = CheatDetectionTestDatabase::insertRule($this->database, [
            'rule_type' => 'unobtainable',
            'mode' => $mode,
            'np_communication_id' => $npCommunicationId,
            'label' => $npCommunicationId,
            'order_id' => $orderId,
        ]);

        return $this->rules->findById($id) ?? throw new RuntimeException('Rule not stored.');
    }

    private function status(int $accountId): int
    {
        $statement = $this->database->prepare('SELECT status FROM player WHERE account_id = ?');
        $statement->execute([$accountId]);

        return (int) $statement->fetchColumn();
    }

    private function logMessages(): string
    {
        return implode("\n", $this->database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN));
    }
}
