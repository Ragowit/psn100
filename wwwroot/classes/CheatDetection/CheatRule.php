<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class CheatRule
{
    private const string NP_COMMUNICATION_ID_PATTERN = '/^[A-Z0-9_]{1,12}$/';

    public function __construct(
        public int $id,
        public CheatRuleType $type,
        public CheatRuleMode $mode,
        public bool $isActive,
        public string $npCommunicationId,
        public string $label,
        public int $orderId,
        public ?int $secondOrderId = null,
        public ?DateTimeImmutable $earnedFrom = null,
        public ?DateTimeImmutable $earnedBefore = null,
        public bool $absoluteDifference = false,
        public ?int $minSeconds = null,
        public ?int $maxSeconds = null,
        public ?int $minCount = null,
        public string $note = '',
    ) {
        if (preg_match(self::NP_COMMUNICATION_ID_PATTERN, $npCommunicationId) !== 1) {
            throw new InvalidArgumentException('Invalid np_communication_id: ' . $npCommunicationId);
        }

        if ($orderId < 0 || ($secondOrderId !== null && $secondOrderId < 0)) {
            throw new InvalidArgumentException('Trophy order ids cannot be negative.');
        }

        match ($type) {
            CheatRuleType::UNOBTAINABLE => $this->assertUnobtainable(),
            CheatRuleType::PAIR_TIMING => $this->assertPairTiming(),
            CheatRuleType::AFTER_MARKER => $this->assertAfterMarker(),
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            type: CheatRuleType::from((string) $row['rule_type']),
            mode: CheatRuleMode::from((string) $row['mode']),
            isActive: (bool) (int) $row['is_active'],
            npCommunicationId: (string) $row['np_communication_id'],
            label: (string) $row['label'],
            orderId: (int) $row['order_id'],
            secondOrderId: self::nullableInt($row['second_order_id'] ?? null),
            earnedFrom: self::nullableDate($row['earned_from'] ?? null),
            earnedBefore: self::nullableDate($row['earned_before'] ?? null),
            absoluteDifference: (bool) (int) ($row['absolute_difference'] ?? 0),
            minSeconds: self::nullableInt($row['min_seconds'] ?? null),
            maxSeconds: self::nullableInt($row['max_seconds'] ?? null),
            minCount: self::nullableInt($row['min_count'] ?? null),
            note: (string) ($row['note'] ?? ''),
        );
    }

    /**
     * The same rule with another mode and on/off state.
     */
    #[\NoDiscard]
    public function withState(CheatRuleMode $mode, bool $isActive): self
    {
        if ($mode === $this->mode && $isActive === $this->isActive) {
            return $this;
        }

        return new self(
            id: $this->id,
            type: $this->type,
            mode: $mode,
            isActive: $isActive,
            npCommunicationId: $this->npCommunicationId,
            label: $this->label,
            orderId: $this->orderId,
            secondOrderId: $this->secondOrderId,
            earnedFrom: $this->earnedFrom,
            earnedBefore: $this->earnedBefore,
            absoluteDifference: $this->absoluteDifference,
            minSeconds: $this->minSeconds,
            maxSeconds: $this->maxSeconds,
            minCount: $this->minCount,
            note: $this->note,
        );
    }

    /**
     * Whether both rules match the same trophies and players. Label, note,
     * mode and on/off state do not count.
     */
    #[\NoDiscard]
    public function hasSameDefinition(self $other): bool
    {
        return $this->id === $other->id
            && $this->type === $other->type
            && $this->npCommunicationId === $other->npCommunicationId
            && $this->orderId === $other->orderId
            && $this->secondOrderId === $other->secondOrderId
            && $this->earnedFrom?->format('Y-m-d H:i:s') === $other->earnedFrom?->format('Y-m-d H:i:s')
            && $this->earnedBefore?->format('Y-m-d H:i:s') === $other->earnedBefore?->format('Y-m-d H:i:s')
            && $this->absoluteDifference === $other->absoluteDifference
            && $this->minSeconds === $other->minSeconds
            && $this->maxSeconds === $other->maxSeconds
            && $this->minCount === $other->minCount;
    }

    /**
     * Human readable description of what the rule looks for, e.g. "#33 → #34 within 60 s".
     */
    #[\NoDiscard]
    public function describe(): string
    {
        return match ($this->type) {
            CheatRuleType::UNOBTAINABLE => 'Trophy #' . $this->orderId . ' earned' . $this->describeDateWindow(),
            CheatRuleType::PAIR_TIMING => $this->describePairTiming(),
            CheatRuleType::AFTER_MARKER => sprintf(
                'At least %d other trophies earned at or after trophy #%d',
                (int) $this->minCount,
                $this->orderId
            ),
        };
    }

    private function describeDateWindow(): string
    {
        $parts = [];

        if ($this->earnedFrom !== null) {
            $parts[] = 'from ' . $this->earnedFrom->format('Y-m-d H:i:s');
        }

        if ($this->earnedBefore !== null) {
            $parts[] = 'before ' . $this->earnedBefore->format('Y-m-d H:i:s');
        }

        return $parts === [] ? '' : ' (' . implode(', ', $parts) . ')';
    }

    private function describePairTiming(): string
    {
        $difference = $this->absoluteDifference ? '|#%2$d − #%1$d|' : '#%2$d − #%1$d';
        $range = match (true) {
            $this->minSeconds !== null && $this->maxSeconds !== null => sprintf(
                'between %d and %d s',
                $this->minSeconds,
                $this->maxSeconds
            ),
            $this->minSeconds !== null => sprintf('≥ %d s', $this->minSeconds),
            default => sprintf('≤ %d s', (int) $this->maxSeconds),
        };

        return sprintf($difference, $this->orderId, (int) $this->secondOrderId) . ' ' . $range;
    }

    private function assertUnobtainable(): void
    {
        if ($this->earnedFrom !== null && $this->earnedBefore !== null && $this->earnedFrom >= $this->earnedBefore) {
            throw new InvalidArgumentException('earned_from must be before earned_before.');
        }
    }

    private function assertPairTiming(): void
    {
        if ($this->secondOrderId === null || $this->secondOrderId === $this->orderId) {
            throw new InvalidArgumentException('Pair timing rules need two different trophies.');
        }

        if ($this->minSeconds === null && $this->maxSeconds === null) {
            throw new InvalidArgumentException('Pair timing rules need min_seconds and/or max_seconds.');
        }

        if ($this->minSeconds !== null && $this->maxSeconds !== null && $this->minSeconds > $this->maxSeconds) {
            throw new InvalidArgumentException('min_seconds cannot be greater than max_seconds.');
        }
    }

    private function assertAfterMarker(): void
    {
        if ($this->minCount === null || $this->minCount < 1) {
            throw new InvalidArgumentException('After marker rules need a positive min_count.');
        }
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    private static function nullableDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value);
        if ($date === false) {
            throw new InvalidArgumentException('Invalid rule date: ' . (string) $value);
        }

        return $date;
    }
}
