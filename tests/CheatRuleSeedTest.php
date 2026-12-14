<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';
require_once __DIR__ . '/../wwwroot/classes/CheatDetection/CheatRuleRepository.php';

/**
 * Guards database/cheat_rule.sql, the migration that seeds cheat_rule from the
 * rules admin/possible.php uses today.
 */
final class CheatRuleSeedTest extends TestCase
{
    private const string SEED_FILE = __DIR__ . '/../database/cheat_rule.sql';

    public function testEverySeededRowIsAValidActiveAutoRule(): void
    {
        $rules = $this->loadSeededRules();

        $this->assertTrue($rules !== []);
        foreach ($rules as $rule) {
            $this->assertTrue($rule->isActive, 'Rule ' . $rule->id . ' should be active.');
            $this->assertSame(CheatRuleMode::AUTO, $rule->mode, 'Rule ' . $rule->id . ' should be auto.');
        }
    }

    public function testSeedCoversEveryPossibleCheaterRule(): void
    {
        $generalRules = require __DIR__ . '/../wwwroot/config/possible-cheater-general-rules.php';
        $sections = require __DIR__ . '/../wwwroot/config/possible-cheater-sections.php';
        $expectedUnobtainable = array_sum(array_map(static fn(array $group): int => count($group['conditions']), $generalRules));

        $counts = ['unobtainable' => 0, 'pair_timing' => 0, 'after_marker' => 0];
        foreach ($this->loadSeededRules() as $rule) {
            $counts[$rule->type->value]++;
        }

        $this->assertSame($expectedUnobtainable, $counts['unobtainable']);
        $this->assertSame(count($sections), $counts['pair_timing'] + $counts['after_marker']);
    }

    public function testSeedTranslatesDateOperators(): void
    {
        $byKey = [];
        foreach ($this->loadSeededRules() as $rule) {
            $byKey[$rule->npCommunicationId . '#' . $rule->orderId] = $rule;
        }

        // earned_date >= '2015-01-01'
        $this->assertSame('2015-01-01 00:00:00', $byKey['NPWR00550_00#4']->earnedFrom?->format('Y-m-d H:i:s'));
        // earned_date <= '2020-04-12' is the same as earned_date < '2020-04-12 00:00:01'
        $this->assertSame('2020-04-12 00:00:01', $byKey['NPWR14225_00#6']->earnedBefore?->format('Y-m-d H:i:s'));
    }

    /**
     * @return list<CheatRule>
     */
    private function loadSeededRules(): array
    {
        $sql = (string) file_get_contents(self::SEED_FILE);
        $start = strpos($sql, 'INSERT INTO `cheat_rule`');
        $end = strpos($sql, ";\n", (int) $start);
        $this->assertTrue($start !== false && $end !== false, 'Seed INSERT not found.');

        $database = CheatDetectionTestDatabase::create();
        $database->exec(substr($sql, (int) $start, (int) $end - (int) $start));

        return new CheatRuleRepository($database)->findActive();
    }
}
