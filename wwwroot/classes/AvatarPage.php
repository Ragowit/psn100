<?php

declare(strict_types=1);

namespace PSN100;

final readonly class AvatarPage
{
    private const int PAGE_SIZE = 48;

    private Paginator $paginator;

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
            $page = new Paginator($page, $avatarService->countAvatars(), $limit)->getCurrentPage();
            $list = $avatarService->getAvatars($page, $limit);
        }

        $this->paginator = new Paginator($page, $list->total, $limit);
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

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @return list<Avatar>
     */
    public function getAvatars(): array
    {
        return $this->avatars;
    }
}
