<?php

declare(strict_types=1);

require_once __DIR__ . '/PsnImageEncoding.php';

/**
 * Decoded properties of one downloaded image file.
 */
final readonly class PsnImageFingerprint
{
    public function __construct(
        final public int $width,
        final public int $height,
        final public PsnImageEncoding $encoding,
        /** MD5 of the decoded RGBA pixels; the legacy filename hash. */
        final public string $pixelMd5,
        /** 64-bit luminance difference hash as 16 hex characters. */
        final public string $dHash,
        final public int $byteSize,
    ) {
    }

    /**
     * "Best" rule: a better encoding always wins; for the same lossy encoding the larger
     * file wins. Ties keep the existing file so stored artwork never flip-flops.
     */
    public function isBetterThan(PsnImageEncoding $otherEncoding, int $otherByteSize): bool
    {
        $rankDifference = $this->encoding->rank() <=> $otherEncoding->rank();
        if ($rankDifference !== 0) {
            return $rankDifference > 0;
        }

        return $this->encoding->isLossy() && $this->byteSize > $otherByteSize;
    }
}
