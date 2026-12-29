<?php

declare(strict_types=1);

namespace PSN100;

final readonly class NavigationState
{
    private function __construct(
        private string $sort,
        private string $player,
        private string $filter,
        private string $search,
        private NavigationSection $activeSection,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     * @param array<string, mixed> $server
     */
    #[\NoDiscard]
    public static function fromGlobals(array $server, array $queryParameters): self
    {
        $requestPath = RequestUriPath::fromUri((string) ($server['REQUEST_URI'] ?? '/')) ?: '/';

        $sort = self::sanitizeQueryValue($queryParameters['sort'] ?? '');
        $player = self::sanitizeQueryValue($queryParameters['player'] ?? '');
        $filter = self::sanitizeQueryValue($queryParameters['filter'] ?? '');
        $search = self::sanitizeQueryValue($queryParameters['search'] ?? '');

        return new self(
            $sort,
            $player,
            $filter,
            $search,
            self::resolveActiveSection($requestPath)
        );
    }

    public function getSort(): string
    {
        return $this->sort;
    }

    public function getPlayer(): string
    {
        return $this->player;
    }

    public function getFilter(): string
    {
        return $this->filter;
    }

    public function getSearch(): string
    {
        return $this->search;
    }

    public function isSectionActive(NavigationSection $section): bool
    {
        return $this->activeSection === $section;
    }

    private static function sanitizeQueryValue(mixed $value): string
    {
        $value = RequestParameter::firstScalar($value) ?? '';

        return ((string) $value) |> Html::escape(...);
    }

    private static function resolveActiveSection(string $requestPath): NavigationSection
    {
        return match (true) {
            str_starts_with($requestPath, '/leaderboard') || str_starts_with($requestPath, '/player')
                => NavigationSection::Leaderboard,
            str_starts_with($requestPath, '/game') => NavigationSection::Game,
            str_starts_with($requestPath, '/trophy') => NavigationSection::Trophy,
            str_starts_with($requestPath, '/avatar') => NavigationSection::Avatar,
            str_starts_with($requestPath, '/about') => NavigationSection::About,
            default => NavigationSection::Home,
        };
    }
}
