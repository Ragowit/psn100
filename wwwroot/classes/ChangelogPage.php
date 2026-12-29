<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class ChangelogPage
{
    private const string DEFAULT_TITLE = 'Changelog ~ PSN 100%';

    /**
     * @param ChangelogDateGroup[] $dateGroups
     */
    private function __construct(
        private Paginator $paginator,
        private array $dateGroups,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function create(PDO $database, Utility $utility, array $queryParameters): self
    {
        $service = new ChangelogService($database);

        return self::fromService($service, $utility, $queryParameters);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromService(ChangelogService $service, Utility $utility, array $queryParameters): self
    {
        $paginator = new Paginator(
            RequestParameter::toPage($queryParameters['page'] ?? null),
            $service->getTotalChangeCount(),
            ChangelogService::PAGE_SIZE
        );
        $entries = $service->getChanges($paginator);

        $presenters = array_map(
            static fn(ChangelogEntry $entry): ChangelogEntryPresenter => new ChangelogEntryPresenter($entry, $utility),
            $entries
        );

        $dateGroups = self::groupPresentersByDate($presenters);

        return new self($paginator, $dateGroups);
    }

    public function getTitle(): string
    {
        return self::DEFAULT_TITLE;
    }

    /**
     * @return ChangelogDateGroup[]
     */
    public function getDateGroups(): array
    {
        return $this->dateGroups;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @param ChangelogEntryPresenter[] $presenters
     * @return ChangelogDateGroup[]
     */
    private static function groupPresentersByDate(array $presenters): array
    {
        if ($presenters === []) {
            return [];
        }

        $grouped = [];
        foreach ($presenters as $presenter) {
            $dateLabel = $presenter->getDateLabel();
            $grouped[$dateLabel] ??= [];
            $grouped[$dateLabel][] = $presenter;
        }

        $dateGroups = [];
        foreach ($grouped as $dateLabel => $entries) {
            $dateGroups[] = new ChangelogDateGroup($dateLabel, $entries);
        }

        return $dateGroups;
    }
}
