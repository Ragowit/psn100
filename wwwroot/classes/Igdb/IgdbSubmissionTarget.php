<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * The trophy list a visitor's IGDB submission is about, and its current link.
 *
 * A merged child list without its own link shows (and is reported through)
 * its merged parent's link, so submissions go to the parent.
 */
final readonly class IgdbSubmissionTarget
{
    public function __construct(
        public string $npCommunicationId,
        public ?IgdbLink $link,
    ) {
    }
}
