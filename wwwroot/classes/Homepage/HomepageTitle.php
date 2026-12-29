<?php

declare(strict_types=1);

namespace PSN100\Homepage;

use PSN100\HistoryIconType;
use PSN100\RouteName;
use PSN100\Slug;

readonly class HomepageTitle extends HomepageItem
{
    protected function __construct(
        private int $id,
        private string $name,
        string $iconUrl,
        string $platform,
        HistoryIconType $iconType,
    ) {
        parent::__construct($iconUrl, $platform, $iconType);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPath(): string
    {
        return RouteName::Game->getPath(Slug::create($this->id, $this->name));
    }
}
