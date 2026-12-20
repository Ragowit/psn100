<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use PSN100\Psn100Logger;

final readonly class IgdbSyncService
{
    public function __construct(
        private IgdbGameFetcher $fetcher,
        private IgdbGameRepository $games,
        private IgdbLinkRepository $links,
        private ?Psn100Logger $logger = null,
    ) {
    }

    /**
     * Fetches games that were linked since the last run.
     *
     * @return int games stored
     */
    public function syncUnfetched(): int
    {
        return $this->fetchAndStore($this->links->findUnfetchedGameIds());
    }

    /**
     * Refetches linked games that changed on IGDB after $since.
     *
     * @return int games stored
     */
    public function syncChanged(DateTimeImmutable $since): int
    {
        $changed = $this->fetcher->findChangedGameIds($this->links->findLinkedGameIds(), $since);

        return $this->fetchAndStore($changed);
    }

    /**
     * Refetches every linked game and removes games nothing links to.
     *
     * @return int games stored
     */
    public function syncAll(): int
    {
        $stored = $this->fetchAndStore($this->links->findLinkedGameIds());
        $this->games->deleteUnlinked();

        return $stored;
    }

    /**
     * @param list<int> $ids
     */
    private function fetchAndStore(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        $fetched = $this->fetcher->fetchGames($ids);
        foreach ($fetched as $game) {
            $this->games->save($game);
        }

        $this->links->clearMissing(array_keys($fetched));

        $missing = array_values(array_diff($ids, array_keys($fetched)));
        $newlyMissing = $this->links->markMissing($missing, new DateTimeImmutable('now'));
        if ($newlyMissing !== [] && $this->logger !== null) {
            $this->logger->log(sprintf(
                'IGDB has no usable game with ID %s. Check the IGDB ID on the trophy lists linked to it.',
                implode(', ', $newlyMissing)
            ));
        }

        return count($fetched);
    }
}
