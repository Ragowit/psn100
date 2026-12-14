<?php

declare(strict_types=1);

require_once __DIR__ . '/CheatDetectionPlayerResult.php';
require_once __DIR__ . '/CheatRule.php';

/**
 * Compares what the rules find with who is flagged today, without changing anything.
 */
final readonly class CheatDetectionDryRunReport
{
    /**
     * @param list<CheatRule> $rules
     * @param list<CheatDetectionPlayerResult> $wouldBeFlagged Not flagged today, matched by at least one auto rule.
     * @param list<CheatDetectionPlayerResult> $needsReview Not flagged today, matched only by review rules.
     * @param list<CheatDetectionPlayerResult> $alreadyFlagged Flagged today and matched by at least one rule.
     * @param list<array{account_id: int, online_id: string}> $flaggedWithoutFinding Flagged today, matched by no rule.
     * @param array<int, int> $matchCountByRuleId
     */
    public function __construct(
        public array $rules,
        public array $wouldBeFlagged,
        public array $needsReview,
        public array $alreadyFlagged,
        public array $flaggedWithoutFinding,
        public array $matchCountByRuleId,
    ) {
    }

    public function getMatchCount(CheatRule $rule): int
    {
        return $this->matchCountByRuleId[$rule->id] ?? 0;
    }
}
