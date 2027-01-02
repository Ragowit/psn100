<?php

declare(strict_types=1);

namespace PSN100\History;

/**
 * The base game, or a DLC, in one version of a game's trophy data.
 */
final readonly class HistoryGroup
{
    public function __construct(
        public string $id,
        public HistoryValue $name,
        public HistoryValue $detail,
        public HistoryValue $icon,
    ) {
    }

    /**
     * @param array<string, string|int|null> $row
     * @param ?array<string, string|int|null> $rowBefore the group as it was before, if it was there
     */
    #[\NoDiscard]
    public static function fromRows(array $row, ?array $rowBefore): self
    {
        return new self(
            (string) $row['group_id'],
            HistoryValue::fromRows('name', $row, $rowBefore),
            HistoryValue::fromRows('detail', $row, $rowBefore),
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
            || $this->icon->isChanged();
    }
}
