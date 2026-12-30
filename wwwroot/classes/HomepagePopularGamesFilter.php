<?php

declare(strict_types=1);

namespace PSN100;

final readonly class HomepagePopularGamesFilter
{
    public const string PLATFORM_ALL = '';

    private function __construct(
        private string $platform,
        private bool $exclusiveOnly,
    ) {
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(array $query): self
    {
        $platform = self::normalizePlatform($query['platform'] ?? null);
        $exclusiveOnly = RequestParameter::toBool($query['exclusive'] ?? null);

        return new self($platform, $exclusiveOnly);
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function hasPlatformFilter(): bool
    {
        return $this->platform !== self::PLATFORM_ALL;
    }

    public function isExclusiveOnly(): bool
    {
        return $this->exclusiveOnly;
    }

    public function isPlatformSelected(string $platform): bool
    {
        return $this->platform === $platform;
    }

    public function getPlatformDatabaseValue(): string
    {
        return Platform::tryFrom($this->platform)?->label() ?? '';
    }

    /**
     * @return array<string, string>
     */
    public static function getPlatformOptions(): array
    {
        return [self::PLATFORM_ALL => 'All'] + Platform::labelsByValue();
    }

    private static function normalizePlatform(mixed $value): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return self::PLATFORM_ALL;
        }

        $platform = ((string) $value) |> trim(...) |> strtolower(...);

        return Platform::tryFrom($platform)->value ?? self::PLATFORM_ALL;
    }
}
