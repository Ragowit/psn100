<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The platforms that a list is filtered by. Without any, it has the games of all platforms.
 */
final readonly class PlatformFilter
{
    /**
     * @param list<Platform> $platforms
     */
    public function __construct(private array $platforms = [])
    {
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query): self
    {
        return new self(array_values(array_filter(
            Platform::cases(),
            static fn (Platform $platform): bool => RequestParameter::toBool($query[$platform->value] ?? null)
        )));
    }

    public function isEmpty(): bool
    {
        return $this->platforms === [];
    }

    /**
     * What a link needs to filter by the same platforms.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function getQuery(): array
    {
        return array_fill_keys(array_column($this->platforms, 'value'), 'true');
    }

    /**
     * The condition on trophy_title tt for a game on any of the platforms.
     *
     * @return non-empty-string
     */
    #[\NoDiscard]
    public function toSql(): string
    {
        return $this->isEmpty()
            ? 'TRUE'
            : '(' . implode(' OR ', array_map(PlatformSql::conditionFor(...), $this->platforms)) . ')';
    }

    /**
     * @return list<FilterCheckbox>
     */
    #[\NoDiscard]
    public function getCheckboxes(): array
    {
        return array_map(
            fn (Platform $platform): FilterCheckbox => new FilterCheckbox(
                $platform->value,
                $platform->label(),
                in_array($platform, $this->platforms, true)
            ),
            Platform::cases()
        );
    }
}
