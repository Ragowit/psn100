<?php

declare(strict_types=1);

namespace PSN100;

final readonly class AvatarPage
{
    private const int PAGE_SIZE = 48;

    private ChangelogPaginator $paginator;

    /**
     * @var list<Avatar>
     */
    private array $avatars;

    public function __construct(
        AvatarService $avatarService,
        int $requestedPage = 1,
        int $limit = self::PAGE_SIZE,
    ) {
        $page = max($requestedPage, 1);
        $list = $avatarService->getAvatars($page, $limit);

        if ($list->avatars === [] && $page > 1) {
            // There is no such page, so show the last one.
            $page = new ChangelogPaginator($page, $avatarService->countAvatars(), $limit)->getCurrentPage();
            $list = $avatarService->getAvatars($page, $limit);
        }

        $this->paginator = new ChangelogPaginator($page, $list->total, $limit);
        $this->avatars = $list->avatars;
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromQueryParameters(
        AvatarService $avatarService,
        array $queryParameters,
        int $limit = self::PAGE_SIZE,
    ): self {
        return new self($avatarService, RequestParameter::toPage($queryParameters['page'] ?? null), $limit);
    }

    public function getCurrentPage(): int
    {
        return $this->paginator->getCurrentPage();
    }

    public function getLastPage(): int
    {
        return $this->paginator->getLastPageNumber();
    }

    /**
     * @return list<Avatar>
     */
    public function getAvatars(): array
    {
        return $this->avatars;
    }
}
