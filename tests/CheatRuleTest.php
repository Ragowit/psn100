<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleType;

require_once __DIR__ . '/TestCase.php';

final class CheatRuleTest extends TestCase
{
    public function testFromRowBuildsUnobtainableRuleWithDateWindow(): void
    {
        $rule = CheatRule::fromRow([
            'id' => '7',
            'rule_type' => 'unobtainable',
            'mode' => 'auto',
            'is_active' => '1',
            'np_communication_id' => 'NPWR00550_00',
            'label' => 'Planet Minigolf',
            'order_id' => '4',
            'second_order_id' => null,
            'earned_from' => '2015-01-01 00:00:00',
            'earned_before' => null,
            'absolute_difference' => '0',
            'min_seconds' => null,
            'max_seconds' => null,
            'min_count' => null,
            'note' => 'Bugged after server shutdown',
        ]);

        $this->assertSame(7, $rule->id);
        $this->assertSame(CheatRuleType::UNOBTAINABLE, $rule->type);
        $this->assertSame(CheatRuleMode::AUTO, $rule->mode);
        $this->assertTrue($rule->isActive);
        $this->assertSame('Trophy #4 earned (from 2015-01-01 00:00:00)', $rule->describe());
    }

    public function testDescribePairTimingAndAfterMarker(): void
    {
        $tooFast = new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00481_00', 'FUEL', 33, 34, absoluteDifference: true, maxSeconds: 60);
        $wrongOrder = new CheatRule(2, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR01103_00', 'RoF', 38, 48, maxSeconds: 0);
        $marker = new CheatRule(3, CheatRuleType::AFTER_MARKER, CheatRuleMode::REVIEW, true, 'NPWR00623_00', 'Terminator', 9, minCount: 9);

        $this->assertSame('|#34 − #33| ≤ 60 s', $tooFast->describe());
        $this->assertSame('#48 − #38 ≤ 0 s', $wrongOrder->describe());
        $this->assertSame('At least 9 other trophies earned at or after trophy #9', $marker->describe());
    }

    public function testRejectsInvalidRules(): void
    {
        $cases = [
            'pair without second trophy' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1, maxSeconds: 5),
            'pair with same trophy twice' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1, 1, maxSeconds: 5),
            'pair without bounds' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1, 2),
            'pair with min above max' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::PAIR_TIMING, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1, 2, minSeconds: 10, maxSeconds: 5),
            'marker without count' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::AFTER_MARKER, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1),
            'empty date window' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::UNOBTAINABLE, CheatRuleMode::AUTO, true, 'NPWR00001_00', 'x', 1, earnedFrom: new DateTimeImmutable('2020-01-02'), earnedBefore: new DateTimeImmutable('2020-01-01')),
            'unsafe np id' => static fn(): CheatRule => new CheatRule(1, CheatRuleType::UNOBTAINABLE, CheatRuleMode::AUTO, true, "NPWR' OR 1=1", 'x', 1),
        ];

        foreach ($cases as $name => $factory) {
            try {
                $factory();
                $this->fail('Expected InvalidArgumentException for: ' . $name);
            } catch (InvalidArgumentException) {
                // expected
            }
        }
    }
}
