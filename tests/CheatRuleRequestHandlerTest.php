<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\CheatRuleRequestHandler;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\CheatDetection\CheatRuleType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';
require_once __DIR__ . '/../wwwroot/classes/Psn100Logger.php';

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

        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'add',
            'rule_type' => 'pair_timing',
            'mode' => 'auto',
            'np_communication_id' => ' npwr00481_00 ',
            'label' => 'FUEL (33 <-> 34)',
            'order_id' => '33',
            'second_order_id' => '34',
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
        $this->assertSame(34, $rule->secondOrderId);
        $this->assertTrue($rule->absoluteDifference);
        $this->assertSame(null, $rule->minSeconds);
        $this->assertSame(60, $rule->maxSeconds);
        $this->assertSame(null, $rule->earnedFrom, 'Date fields are ignored for pair rules.');
        $this->assertSame(null, $rule->minCount, 'Count is ignored for pair rules.');
        $this->assertSame('Community thread', $rule->note);
    }

    public function testAddUnobtainableRuleParsesDates(): void
    {
        $result = $this->handler->handle(new AdminRequest('POST', [
            'action' => 'add',
            'rule_type' => 'unobtainable',
            'mode' => 'review',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => '2',
            'earned_from' => '2019-12-06',
            'earned_before' => '2020-01-01 12:30:00',
        ]));

        $this->assertSame(null, $result->errorMessage);
        $rule = $this->rules->findAll()[0];
        $this->assertSame(CheatRuleMode::REVIEW, $rule->mode);
        $this->assertSame('2019-12-06 00:00:00', $rule->earnedFrom?->format('Y-m-d H:i:s'));
        $this->assertSame('2020-01-01 12:30:00', $rule->earnedBefore?->format('Y-m-d H:i:s'));
    }

    public function testAddRejectsInvalidInput(): void
    {
        $valid = [
            'action' => 'add',
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'np_communication_id' => 'NPWR00481_00',
            'label' => 'FUEL',
            'order_id' => '2',
        ];
        $cases = [
            'No game with ID NPWR99999_00 exists.' => ['np_communication_id' => 'NPWR99999_00'],
            'Choose a rule type.' => ['rule_type' => 'something'],
            'Trophy must be a whole number.' => ['order_id' => 'abc'],
            'Earned from must be a date (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).' => ['earned_from' => '2020-13-45'],
            'Pair timing rules need two different trophies.' => ['rule_type' => 'pair_timing', 'max_seconds' => '5'],
        ];

        foreach ($cases as $expected => $override) {
            $result = $this->handler->handle(new AdminRequest('POST', array_replace($valid, $override)));
            $this->assertSame($expected, $result->errorMessage);
        }

        $this->assertSame([], $this->rules->findAll());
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
}
