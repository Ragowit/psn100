<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class HomepageController
{
    public function __construct(
        private HomepagePage $homepagePage,
    ) {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $contentService = new HomepageContentService($database);
        $homepagePage = new HomepagePage($contentService);

        return new self($homepagePage);
    }

    #[\NoDiscard]
    public function withPopularGamesFilter(HomepagePopularGamesFilter $filter): self
    {
        return clone($this, [
            'homepagePage' => $this->homepagePage->withPopularGamesFilter($filter),
        ]);
    }

    public function getViewModel(): HomepageViewModel
    {
        return $this->homepagePage->buildViewModel();
    }
}
