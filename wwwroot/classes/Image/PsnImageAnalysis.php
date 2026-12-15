<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * Fingerprint of an image plus an 8x8 RGB thumbnail (hex) used to pre-filter
 * duplicate candidates cheaply before a full pixel comparison.
 */
final readonly class PsnImageAnalysis
{
    public function __construct(
        final public PsnImageFingerprint $fingerprint,
        final public string $thumbnail,
    ) {
    }
}
