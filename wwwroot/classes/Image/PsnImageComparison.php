<?php

declare(strict_types=1);

/**
 * Result of comparing two equally sized images pixel by pixel.
 *
 * Both images are composited on black and on white because a lossy derivative may have
 * been flattened onto either background. The images count as the same picture when one
 * of the two composites passes both the global (PSNR) and the local (worst 16x16 block)
 * threshold, and, when both images carry transparency, their alpha channels agree too.
 */
final readonly class PsnImageComparison
{
    public const float MIN_PSNR_DB = 24.0;
    public const float MAX_BLOCK_LUMA_DIFFERENCE = 12.0;
    public const float MAX_BLOCK_ALPHA_DIFFERENCE = 12.0;

    public function __construct(
        final public float $psnrOnBlack,
        final public float $psnrOnWhite,
        final public float $maxBlockLumaOnBlack,
        final public float $maxBlockLumaOnWhite,
        /** Null when at most one of the images has transparency. */
        final public ?float $maxBlockAlpha,
    ) {
    }

    public function isSameImage(): bool
    {
        $matchesOnBlack = $this->psnrOnBlack >= self::MIN_PSNR_DB
            && $this->maxBlockLumaOnBlack <= self::MAX_BLOCK_LUMA_DIFFERENCE;
        $matchesOnWhite = $this->psnrOnWhite >= self::MIN_PSNR_DB
            && $this->maxBlockLumaOnWhite <= self::MAX_BLOCK_LUMA_DIFFERENCE;

        if (!$matchesOnBlack && !$matchesOnWhite) {
            return false;
        }

        return $this->maxBlockAlpha === null || $this->maxBlockAlpha <= self::MAX_BLOCK_ALPHA_DIFFERENCE;
    }

    public function describe(): string
    {
        return sprintf(
            'psnr=%s/%s dB block=%.1f/%.1f alpha=%s',
            is_infinite($this->psnrOnBlack) ? 'inf' : sprintf('%.1f', $this->psnrOnBlack),
            is_infinite($this->psnrOnWhite) ? 'inf' : sprintf('%.1f', $this->psnrOnWhite),
            $this->maxBlockLumaOnBlack,
            $this->maxBlockLumaOnWhite,
            $this->maxBlockAlpha === null ? '-' : sprintf('%.1f', $this->maxBlockAlpha),
        );
    }
}
