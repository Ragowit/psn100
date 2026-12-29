<?php

declare(strict_types=1);

namespace PSN100;

final readonly class AvatarPage
{
    private int $currentPage;

    private int $limit;

    private int $totalAvatarCount;

    private int $totalPages;

    /**
     * @var Avatar[]
     */
    private array $avatars;

    public function __construct(
        private AvatarService $avatarService,
        int $currentPage = 1,
        int $limit = 48,
    ) {
        $this->limit = max($limit, 1);

        $requestedPage = max($currentPage, 1);

        $this->totalAvatarCount = $this->avatarService->getTotalUniqueAvatarCount();
        $this->totalPages = $this->calculateTotalPages();

        $this->currentPage = $this->normalizePageNumber($requestedPage);
        $this->avatars = $this->avatarService->getAvatars($this->currentPage, $this->limit);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromQueryParameters(
        AvatarService $avatarService,
        array $queryParameters,
        int $limit = 48
    ): self {
        return new self($avatarService, RequestParameter::toPage($queryParameters['page'] ?? null), $limit);
    }

    public function getCurrentPage(): int
    {
        return $this->currentPage;
    }

    public function getTotalPages(): int
    {
        return $this->totalPages;
    }

    /**
     * @return Avatar[]
     */
    public function getAvatars(): array
    {
        return $this->avatars;
    }

    public function getLastPage(): int
    {
        return $this->totalPages > 0 ? $this->totalPages : 1;
    }

    private function calculateTotalPages(): int
    {
        if ($this->totalAvatarCount === 0) {
            return 0;
        }

        return (int) ceil($this->totalAvatarCount / $this->limit);
    }

    private function normalizePageNumber(int $requestedPage): int
    {
        $maximumPage = $this->totalPages > 0 ? $this->totalPages : 1;

        return min($requestedPage, $maximumPage);
    }
}
