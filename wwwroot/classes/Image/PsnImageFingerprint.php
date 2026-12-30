<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * What tells one downloaded image file from another.
 */
final readonly class PsnImageFingerprint
{
    public function __construct(
        final public PsnImageEncoding $encoding,
        /** MD5 of the decoded RGBA pixels; the legacy filename hash. */
        final public string $pixelMd5,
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
