<?php

declare(strict_types=1);

namespace PSN100\History;

/**
 * A text, number or picture in one version of a game's trophy data, and what it was in the version before.
 */
final readonly class HistoryValue
{
    /**
     * @param bool $isNew there is no version before to compare with
     */
    public function __construct(
        public string|int|null $current,
        public string|int|null $previous = null,
        public bool $isNew = false,
    ) {
    }

    /**
     * @param array<string, string|int|null> $row
     * @param ?array<string, string|int|null> $rowBefore the row as it was in the version before, if it was there
     */
    #[\NoDiscard]
    public static function fromRows(string $column, array $row, ?array $rowBefore): self
    {
        return new self(self::read($column, $row), self::read($column, $rowBefore ?? []), $rowBefore === null);
    }

    /**
     * A value that is gone doesn't count: there is nothing to show instead of it.
     */
    public function isChanged(): bool
    {
        return $this->current !== null && $this->current !== $this->previous;
    }

    /**
     * @param array<string, string|int|null> $row
     */
    private static function read(string $column, array $row): string|int|null
    {
        $value = $row[$column] ?? null;

        return $value === '' ? null : $value;
    }
}
