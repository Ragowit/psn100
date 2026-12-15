<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use InvalidArgumentException;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleType;

/**
 * Turns the "add rule" form on admin/cheat-rules.php into a CheatRule.
 */
final readonly class CheatRuleFormParser
{
    private const int MAX_LABEL_LENGTH = 255;

    /**
     * @throws InvalidArgumentException with a message that can be shown to the admin.
     */
    #[\NoDiscard]
    public function parse(AdminRequest $request): CheatRule
    {
        $type = CheatRuleType::tryFrom($request->getPostString('rule_type'))
            ?? throw new InvalidArgumentException('Choose a rule type.');
        $mode = CheatRuleMode::tryFrom($request->getPostString('mode'))
            ?? throw new InvalidArgumentException('Choose a mode.');

        $npCommunicationId = strtoupper($request->getPostString('np_communication_id'));
        if ($npCommunicationId === '') {
            throw new InvalidArgumentException('Game ID (np_communication_id) is required.');
        }

        $label = $request->getPostString('label');
        if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
            throw new InvalidArgumentException('Label is required and can be at most 255 characters.');
        }

        $orderId = $this->optionalInt($request, 'order_id', 'Trophy')
            ?? throw new InvalidArgumentException('Trophy (order id) is required.');

        $isPair = $type === CheatRuleType::PAIR_TIMING;
        $isUnobtainable = $type === CheatRuleType::UNOBTAINABLE;

        return new CheatRule(
            id: 0,
            type: $type,
            mode: $mode,
            isActive: true,
            npCommunicationId: $npCommunicationId,
            label: $label,
            orderId: $orderId,
            secondOrderId: $isPair ? $this->optionalInt($request, 'second_order_id', 'Second trophy') : null,
            earnedFrom: $isUnobtainable ? $this->optionalDate($request, 'earned_from', 'Earned from') : null,
            earnedBefore: $isUnobtainable ? $this->optionalDate($request, 'earned_before', 'Earned before') : null,
            absoluteDifference: $isPair && $request->getPostString('absolute_difference') === '1',
            minSeconds: $isPair ? $this->optionalInt($request, 'min_seconds', 'Min seconds') : null,
            maxSeconds: $isPair ? $this->optionalInt($request, 'max_seconds', 'Max seconds') : null,
            minCount: $type === CheatRuleType::AFTER_MARKER
                ? $this->optionalInt($request, 'min_count', 'Min count')
                : null,
            note: $request->getPostString('note'),
        );
    }

    private function optionalInt(AdminRequest $request, string $key, string $name): ?int
    {
        if ($request->getPostString($key) === '') {
            return null;
        }

        return $request->getPostInt($key)
            ?? throw new InvalidArgumentException($name . ' must be a whole number.');
    }

    private function optionalDate(AdminRequest $request, string $key, string $name): ?DateTimeImmutable
    {
        $value = $request->getPostString($key);
        if ($value === '') {
            return null;
        }

        foreach (['!Y-m-d H:i:s', '!Y-m-d\TH:i:s', '!Y-m-d\TH:i', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false && DateTimeImmutable::getLastErrors() === false) {
                return $date;
            }
        }

        throw new InvalidArgumentException($name . ' must be a date (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).');
    }
}
