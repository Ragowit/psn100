<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\CheatRuleRequestHandler;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\CheatDetection\CheatRuleType;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';

final class CheatRuleRequestHandlerTest extends TestCase
{
    private PDO $database;
    private CheatRuleRepository $rules;
    private CheatRuleRequestHandler $handler;

    protected function setUp(): void
    {
        $this->database = CheatDetectionTestDatabase::create();
        $this->rules = new CheatRuleRepository($this->database);
        $this->handler = new CheatRuleRequestHandler(
            $this->database,
            $this->rules,
            new CheatFlagService($this->database, new Psn100Logger($this->database))
        );
        CheatDetectionTestDatabase::addGame($this->database, 1, 'NPWR00481_00', 'FUEL');
    }

    public function testGetRequestDoesNothing(): void
    {
        $result = $this->handler->handle(new AdminRequest('GET', []));

        $this->assertSame(null, $result->successMessage);
        $this->assertSame(null, $result->errorMessage);
    }

    public function testAddPairRuleStoresAndAppliesIt(): void
    {
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'FastPlayer');
        CheatDetectionTestDatabase::addProgress($this->database, 1, 'NPWR00481_00', [33 => '2020-01-01 10:00:00', 34 => '2020-01-01 10:00:20']);
        $first = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 33);
        $second = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 34);

        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'add',
            'rule_type' => 'pair_timing',
            'mode' => 'auto',
            'label' => 'FUEL (33 <-> 34)',
            'trophy_id' => ' ' . $first . ' ',
            'second_trophy_id' => (string) $second,
            'absolute_difference' => '1',
            'min_seconds' => '',
            'max_seconds' => '60',
            'earned_from' => '2020-01-01',
            'min_count' => '5',
            'note' => 'Community thread',
        ]));

        $this->assertSame(null, $result->errorMessage);
        $this->assertStringContainsString('1 player(s) newly flagged', (string) $result->successMessage);
        $this->assertSame(['FastPlayer'], $result->players);

        $rule = $this->rules->findAll()[0];
        $this->assertSame(CheatRuleType::PAIR_TIMING, $rule->type);
        $this->assertSame('NPWR00481_00', $rule->npCommunicationId);
        $this->assertSame(33, $rule->orderId);
        $this->assertSame(34, $rule->secondOrderId);
        $this->assertTrue($rule->absoluteDifference);
        $this->assertSame(null, $rule->minSeconds);
        $this->assertSame(60, $rule->maxSeconds);
        $this->assertSame(null, $rule->earnedFrom, 'Date fields are ignored for pair rules.');
        $this->assertSame(null, $rule->minCount, 'Count is ignored for pair rules.');
        $this->assertSame('Community thread', $rule->note);
    }

    public function testAddUnobtainableRuleParsesDatesAndDefaultsTheLabel(): void
    {
        $trophyId = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 2);

        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'add',
            'rule_type' => 'unobtainable',
            'mode' => 'review',
            'label' => '',
            'trophy_id' => (string) $trophyId,
            'earned_from' => '2019-12-06',
            'earned_before' => '2020-01-01 12:30:00',
        ]));

        $this->assertSame(null, $result->errorMessage);
        $rule = $this->rules->findAll()[0];
        $this->assertSame(CheatRuleMode::REVIEW, $rule->mode);
        $this->assertSame('FUEL', $rule->label, 'An empty label falls back to the game name.');
        $this->assertSame(2, $rule->orderId);
        $this->assertSame('2019-12-06 00:00:00', $rule->earnedFrom?->format('Y-m-d H:i:s'));
        $this->assertSame('2020-01-01 12:30:00', $rule->earnedBefore?->format('Y-m-d H:i:s'));
    }

    public function testAddRejectsInvalidInput(): void
    {
        $trophyId = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 2);
        CheatDetectionTestDatabase::addGame($this->database, 2, 'NPWR00500_00', 'Other game');
        $otherGameTrophyId = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00500_00', 3);
        $valid = [
            'action' => 'add',
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'label' => 'FUEL',
            'trophy_id' => (string) $trophyId,
        ];
        $cases = [
            'No trophy with ID 99999 exists.' => ['trophy_id' => '99999'],
            // A trophy id far above the order id column's range used to crash the page.
            'No trophy with ID 4294967296 exists.' => ['trophy_id' => '4294967296'],
            'Trophy ID is required.' => ['trophy_id' => ''],
            'Trophy ID must be a positive whole number.' => ['trophy_id' => 'abc'],
            'Choose a rule type.' => ['rule_type' => 'something'],
            'Choose a mode.' => ['mode' => 'sometimes'],
            'Earned from must be a date (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).' => ['earned_from' => '2020-13-45'],
            'Pair timing rules need two different trophies.' => ['rule_type' => 'pair_timing', 'max_seconds' => '5'],
            'Both trophies must be in the same game (trophy ' . $trophyId . ' is in FUEL, trophy '
                . $otherGameTrophyId . ' is in Other game).' => [
                'rule_type' => 'pair_timing',
                'second_trophy_id' => (string) $otherGameTrophyId,
                'max_seconds' => '5',
            ],
            'Max seconds must be a whole number from -2147483648 to 2147483647.' => [
                'rule_type' => 'pair_timing',
                'second_trophy_id' => (string) $trophyId,
                'max_seconds' => '9999999999',
            ],
            'Min count must be a whole number from 1 to 65535.' => ['rule_type' => 'after_marker', 'min_count' => '70000'],
            'Label can be at most 255 characters.' => ['label' => str_repeat('x', 256)],
        ];

        foreach ($cases as $expected => $override) {
            $result = $this->handler->handle(new AdminRequest('POST', array_replace($valid, $override)));
            $this->assertSame($expected, $result->errorMessage);
        }

        $this->assertSame([], $this->rules->findAll());
    }

    public function testEditChangesTheTrophyAndReappliesTheRule(): void
    {
        $oldTrophy = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 2);
        $newTrophy = CheatDetectionTestDatabase::addTrophy($this->database, 'NPWR00481_00', 3);
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'OldMatch');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'NewMatch');
        CheatDetectionTestDatabase::addProgress($this->database, 1, 'NPWR00481_00', [2 => '2020-01-01 00:00:00']);
        CheatDetectionTestDatabase::addProgress($this->database, 2, 'NPWR00481_00', [3 => '2020-01-01 00:00:00']);
        $this->handler->handle(new AdminRequest('POST', [
            'action' => 'add',
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'label' => 'Typo',
            'trophy_id' => (string) $oldTrophy,
        ]));
        $id = $this->rules->findAll()[0]->id;
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));

        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'edit',
            'rule_id' => (string) $id,
            'rule_type' => 'unobtainable',
            'mode' => 'review',
            'label' => 'FUEL',
            'trophy_id' => (string) $newTrophy,
            'note' => 'Fixed',
        ]));

        $this->assertSame(null, $result->errorMessage);
        $this->assertSame(
            'Rule #' . $id . ' updated and applied again. 1 player(s) newly flagged. '
                . '1 player(s) unflagged and queued for a rescan.',
            $result->successMessage
        );
        $this->assertSame(['NewMatch', 'OldMatch'], $result->players);

        $rule = $this->rules->findById($id);
        $this->assertSame(3, $rule?->orderId);
        $this->assertSame('FUEL', $rule?->label);
        $this->assertSame('Fixed', $rule?->note);
        $this->assertSame(CheatRuleMode::AUTO, $rule?->mode, 'The edit form does not change the mode.');
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(2));
        $this->assertSame([$id => 1], new CheatFindingRepository($this->database)->countByRule());
    }

    public function testEditRejectsInvalidInputAndKeepsTheRule(): void
    {
        $id = CheatDetectionTestDatabase::insertRule($this->database, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => 2,
        ]);

        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'edit',
            'rule_id' => (string) $id,
            'rule_type' => 'unobtainable',
            'trophy_id' => '123456789',
        ]));

        $this->assertSame('No trophy with ID 123456789 exists.', $result->errorMessage);
        $this->assertSame(2, $this->rules->findById($id)?->orderId);
    }

    public function testDeleteRemovesTheRuleAndUnflagsItsPlayers(): void
    {
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Player');
        CheatDetectionTestDatabase::addProgress($this->database, 1, 'NPWR00481_00', [2 => '2020-01-01 00:00:00']);
        $id = CheatDetectionTestDatabase::insertRule($this->database, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => 2,
        ]);
        $this->handler->handle(new AdminRequest('POST', ['action' => 'rerun', 'rule_id' => (string) $id]));
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->status(1));

        $result = $this->handler->handle(new AdminRequest('POST', ['action' => 'delete', 'rule_id' => (string) $id]));

        $this->assertSame('Rule #' . $id . ' deleted. 1 player(s) unflagged and queued for a rescan.', $result->successMessage);
        $this->assertSame(['Player'], $result->players);
        $this->assertSame(null, $this->rules->findById($id));
        $this->assertSame([], new CheatFindingRepository($this->database)->countByRule());
        $this->assertSame(PlayerStatus::NORMAL->value, $this->status(1));
    }

    public function testRuleActionsRequireAnExistingRule(): void
    {
        $result = $this->handler->handle(new AdminRequest('POST', ['action' => 'deactivate', 'rule_id' => '42']));

        $this->assertSame('Rule #42 not found.', $result->errorMessage);
    }

    public function testDeactivateAndRerunInactiveRule(): void
    {
        $id = CheatDetectionTestDatabase::insertRule($this->database, [
            'rule_type' => 'unobtainable',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => 2,
        ]);

        $off = $this->handler->handle(new AdminRequest('POST', ['action' => 'deactivate', 'rule_id' => (string) $id]));
        $rerun = $this->handler->handle(new AdminRequest('POST', ['action' => 'rerun', 'rule_id' => (string) $id]));

        $this->assertSame('Rule #' . $id . ' turned off. 0 player(s) unflagged and queued for a rescan.', $off->successMessage);
        $this->assertSame('Rule ' . $id . ' is not active.', $rerun->errorMessage);
    }

    private function status(int $accountId): int
    {
        $statement = $this->database->prepare('SELECT status FROM player WHERE account_id = ?');
        $statement->execute([$accountId]);

        return (int) $statement->fetchColumn();
    }
}
