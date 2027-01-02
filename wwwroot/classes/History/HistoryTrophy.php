<?php

declare(strict_types=1);

namespace PSN100\History;

use PSN100\TrophyMetaStatus;

/**
 * A trophy in one version of a game's trophy data.
 */
final readonly class HistoryTrophy
{
    /**
     * @param TrophyMetaStatus $status what it is today
     * @param HistoryValue $target how much of something to do, when the trophy counts it
     */
    public function __construct(
        public string $groupId,
        public int $orderId,
        public TrophyMetaStatus $status,
        public HistoryValue $name,
        public HistoryValue $detail,
        public HistoryValue $target,
        public HistoryValue $icon,
    ) {
    }

    /**
     * @param array<string, string|int|null> $row
     * @param ?array<string, string|int|null> $rowBefore the trophy as it was before, if it was there
     */
    #[\NoDiscard]
    public static function fromRows(array $row, ?array $rowBefore): self
    {
        return new self(
            (string) $row['group_id'],
            (int) $row['order_id'],
            TrophyMetaStatus::fromValue((int) $row['status']),
            HistoryValue::fromRows('name', $row, $rowBefore),
            HistoryValue::fromRows('detail', $row, $rowBefore),
            HistoryValue::fromRows('progress_target_value', $row, $rowBefore),
            HistoryValue::fromRows('icon_url', $row, $rowBefore),
        );
    }

    public function isNew(): bool
    {
        return $this->name->isNew;
    }

    public function isNewOrChanged(): bool
    {
        return $this->isNew()
            || $this->name->isChanged()
            || $this->detail->isChanged()
            || $this->target->isChanged()
            || $this->icon->isChanged();
    }
}
