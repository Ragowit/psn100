<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Igdb\IgdbLink;

final readonly class GameDetailPageResult
{
    /**
     * @param ?GameDetail $game what the form says: what is saved, or what couldn't be
     */
    public function __construct(
        public ?GameDetail $game,
        public ?IgdbLink $igdbLink,
        public ?AdminNotice $notice,
    ) {
    }
}
