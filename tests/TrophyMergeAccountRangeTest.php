<?php

declare(strict_types=1);

use PSN100\TrophyMergeAccountRange;

final class TrophyMergeAccountRangeTest extends TestCase
{
    public function testChunkSplitsSortedAccountsIntoInclusiveRanges(): void
    {
        $ranges = TrophyMergeAccountRange::chunk([3, 8, 9, 20, 21], 2);

        $this->assertSame(
            [[3, 8], [9, 20], [21, 21]],
            array_map(
                static fn (TrophyMergeAccountRange $range): array => [$range->firstAccountId, $range->lastAccountId],
                $ranges
            )
        );
    }

    public function testChunkOfNoAccountsIsEmpty(): void
    {
        $this->assertSame([], TrophyMergeAccountRange::chunk([], 2000));
    }

    public function testChunkRejectsInvalidBatchSize(): void
    {
        try {
            TrophyMergeAccountRange::chunk([1], 0);
            $this->fail('Expected InvalidArgumentException for batch size 0.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Batch size must be at least 1.', $exception->getMessage());
        }
    }

    public function testConstructorRejectsReversedRange(): void
    {
        try {
            new TrophyMergeAccountRange(10, 5);
            $this->fail('Expected InvalidArgumentException for a reversed range.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Invalid account id range.', $exception->getMessage());
        }
    }
}
