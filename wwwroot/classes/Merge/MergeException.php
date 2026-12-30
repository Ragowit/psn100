<?php

declare(strict_types=1);

namespace PSN100\Merge;

use RuntimeException;

/**
 * Games or trophies that can't be merged, copied or cloned the way someone asked for. The message says why.
 */
final class MergeException extends RuntimeException
{
}
