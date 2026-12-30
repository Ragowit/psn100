<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * Remembers what the scan of a player has started over for.
 *
 * Something odd from Sony is often gone a minute later, so the scan starts over once before it is believed. Without
 * this memory it would start over forever.
 */
final class PlayerScanRetries
{
    private string $player = '';

    /** @var array<string, true> */
    private array $reasons = [];

    /**
     * Forgets what the last player was scanned again for, unless it is the same player.
     */
    public function beginPlayer(string $onlineId): void
    {
        if ($onlineId !== $this->player) {
            $this->player = $onlineId;
            $this->forget();
        }
    }

    /**
     * @return bool True the first time that the reason comes up.
     */
    public function isFirst(string $reason): bool
    {
        $isFirst = !isset($this->reasons[$reason]);
        $this->reasons[$reason] = true;

        return $isFirst;
    }

    public function forget(): void
    {
        $this->reasons = [];
    }
}
