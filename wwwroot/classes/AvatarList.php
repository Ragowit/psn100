<?php

declare(strict_types=1);

namespace PSN100;

final readonly class AvatarList
{
    /**
     * @param list<Avatar> $avatars the avatars of one page
     * @param int $total the number of avatars on all pages, or 0 when the page has none
     */
    public function __construct(
        public array $avatars,
        public int $total,
    ) {
    }
}
