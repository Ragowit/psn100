<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * Result of comparing two equally sized images pixel by pixel.
 *
 * Both images are composited on black and on white because a lossy derivative may have
 * been flattened onto either background. The images count as the same picture when one
 * of the two composites passes the global (PSNR) threshold, the worst 16x16 luminance
 * block, and the worst 6x6 colour window, and, when both images carry transparency,
 * their alpha channels agree too.
 *
 * The colour window catches what the luminance blocks miss: a different digit in a
 * corner ("LEVEL 1" vs "LEVEL 2") or a recoloured tier (bronze vs silver) of an
 * otherwise identical icon.
 */
final readonly class PsnImageComparison
{
    public const float MIN_PSNR_DB = 24.0;
    public const float MAX_BLOCK_LUMA_DIFFERENCE = 12.0;
    public const float MAX_BLOCK_ALPHA_DIFFERENCE = 12.0;
    public const float MAX_LOCAL_COLOR_DIFFERENCE = 24.0;

    public function __construct(
        final public float $psnrOnBlack,
        final public float $psnrOnWhite,
        final public float $maxBlockLumaOnBlack,
        final public float $maxBlockLumaOnWhite,
        /** Null when at most one of the images has transparency. */
        final public ?float $maxBlockAlpha,
        final public float $maxLocalColorOnBlack,
        final public float $maxLocalColorOnWhite,
    ) {
    }

    public function isSameImage(): bool
    {
        $matchesOnBlack = $this->psnrOnBlack >= self::MIN_PSNR_DB
            && $this->maxBlockLumaOnBlack <= self::MAX_BLOCK_LUMA_DIFFERENCE
            && $this->maxLocalColorOnBlack <= self::MAX_LOCAL_COLOR_DIFFERENCE;
        $matchesOnWhite = $this->psnrOnWhite >= self::MIN_PSNR_DB
            && $this->maxBlockLumaOnWhite <= self::MAX_BLOCK_LUMA_DIFFERENCE
            && $this->maxLocalColorOnWhite <= self::MAX_LOCAL_COLOR_DIFFERENCE;

        if (!$matchesOnBlack && !$matchesOnWhite) {
            return false;
        }

        return $this->maxBlockAlpha === null || $this->maxBlockAlpha <= self::MAX_BLOCK_ALPHA_DIFFERENCE;
    }

    public function describe(): string
    {
        return sprintf(
            'psnr=%s/%s dB block=%.1f/%.1f color=%.1f/%.1f alpha=%s',
            is_infinite($this->psnrOnBlack) ? 'inf' : sprintf('%.1f', $this->psnrOnBlack),
            is_infinite($this->psnrOnWhite) ? 'inf' : sprintf('%.1f', $this->psnrOnWhite),
            $this->maxBlockLumaOnBlack,
            $this->maxBlockLumaOnWhite,
            $this->maxLocalColorOnBlack,
            $this->maxLocalColorOnWhite,
            $this->maxBlockAlpha === null ? '-' : sprintf('%.1f', $this->maxBlockAlpha),
        );
    }
}
