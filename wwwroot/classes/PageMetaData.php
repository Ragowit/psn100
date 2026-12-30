<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What a page tells search engines and link previews about itself.
 */
final readonly class PageMetaData
{
    /**
     * @param string $image the path on the site, or an address
     * @param string $url the path on the site, or an address
     */
    public function __construct(
        public string $title,
        public string $description,
        public string $image,
        public string $url,
    ) {
    }
}
