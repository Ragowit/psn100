<?php

declare(strict_types=1);

namespace PSN100;

use InvalidArgumentException;

/**
 * Inclusive account_id range used to split merge progress recalculation into batches.
 */
final readonly class TrophyMergeAccountRange
{
    public function __construct(
        public int $firstAccountId,
        public int $lastAccountId,
    ) {
        if ($firstAccountId < 0 || $lastAccountId < $firstAccountId) {
            throw new InvalidArgumentException('Invalid account id range.');
        }
    }

    /**
     * Splits a sorted list of account ids into consecutive ranges of at most $batchSize accounts.
     *
     * @param list<int> $sortedAccountIds
     * @return list<self>
     */
    public static function chunk(array $sortedAccountIds, int $batchSize): array
    {
        if ($batchSize < 1) {
            throw new InvalidArgumentException('Batch size must be at least 1.');
        }

        $ranges = [];

        foreach (array_chunk($sortedAccountIds, $batchSize) as $batch) {
            $ranges[] = new self($batch[0], $batch[count($batch) - 1]);
        }

        return $ranges;
    }
}
