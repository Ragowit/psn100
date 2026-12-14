<?php

declare(strict_types=1);

require_once __DIR__ . '/PsnImageFingerprint.php';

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
