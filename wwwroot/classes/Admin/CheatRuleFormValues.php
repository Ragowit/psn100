<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleTrophy;

/**
 * What the add/edit form on admin/cheat-rules.php shows: empty, an existing
 * rule, or what the admin sent when it was rejected (so nothing is lost).
 * Values are raw strings; escape them when rendering.
 */
final readonly class CheatRuleFormValues
{
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        public string $ruleType = 'unobtainable',
        public string $mode = 'review',
        public string $trophyId = '',
        public string $secondTrophyId = '',
        public string $label = '',
        public string $earnedFrom = '',
        public string $earnedBefore = '',
        public bool $absoluteDifference = false,
        public string $minSeconds = '',
        public string $maxSeconds = '',
        public string $minCount = '',
        public string $note = '',
    ) {
    }

    #[\NoDiscard]
    public static function fromRequest(AdminRequest $request): self
    {
        return new self(
            ruleType: $request->getPostString('rule_type'),
            mode: $request->getPostString('mode'),
            trophyId: $request->getPostString('trophy_id'),
            secondTrophyId: $request->getPostString('second_trophy_id'),
            label: $request->getPostString('label'),
            earnedFrom: $request->getPostString('earned_from'),
            earnedBefore: $request->getPostString('earned_before'),
            absoluteDifference: $request->getPostString('absolute_difference') === '1',
            minSeconds: $request->getPostString('min_seconds'),
            maxSeconds: $request->getPostString('max_seconds'),
            minCount: $request->getPostString('min_count'),
            note: $request->getPostString('note'),
        );
    }

    /**
     * @param array<int, CheatRuleTrophy> $trophies order id => trophy, for the rule's game
     */
    #[\NoDiscard]
    public static function fromRule(CheatRule $rule, array $trophies): self
    {
        $secondTrophy = $rule->secondOrderId === null ? null : ($trophies[$rule->secondOrderId] ?? null);

        return new self(
            ruleType: $rule->type->value,
            mode: $rule->mode->value,
            trophyId: isset($trophies[$rule->orderId]) ? (string) $trophies[$rule->orderId]->id : '',
            secondTrophyId: $secondTrophy === null ? '' : (string) $secondTrophy->id,
            label: $rule->label,
            earnedFrom: $rule->earnedFrom?->format(self::DATE_FORMAT) ?? '',
            earnedBefore: $rule->earnedBefore?->format(self::DATE_FORMAT) ?? '',
            absoluteDifference: $rule->absoluteDifference,
            minSeconds: $rule->minSeconds === null ? '' : (string) $rule->minSeconds,
            maxSeconds: $rule->maxSeconds === null ? '' : (string) $rule->maxSeconds,
            minCount: $rule->minCount === null ? '' : (string) $rule->minCount,
            note: $rule->note,
        );
    }
}
