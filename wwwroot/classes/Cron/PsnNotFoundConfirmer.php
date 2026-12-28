<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\PlayStation\PsnNotFoundException;

/**
 * Asks PSN once more before a "not found" answer is trusted.
 *
 * Sony sometimes answers 404 for things that exist, and the scan would mark the player as missing.
 */
final readonly class PsnNotFoundConfirmer
{
    /** Short, because missing accounts are checked every day and nearly always are still missing. */
    private const int DELAY_SECONDS = 5;

    /** @param \Closure(int): mixed $sleeper */
    public function __construct(private \Closure $sleeper)
    {
    }

    /**
     * @template T
     * @param \Closure(): T $request
     * @return T
     * @throws PsnNotFoundException When both answers were "not found". Any other failure of the
     *                              second request is thrown as it is, and says nothing about the player.
     */
    public function request(\Closure $request): mixed
    {
        try {
            return $request();
        } catch (PsnNotFoundException) {
            ($this->sleeper)(self::DELAY_SECONDS);

            return $request();
        }
    }
}
