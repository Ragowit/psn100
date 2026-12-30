<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use RuntimeException;

/**
 * Sony answered, but not with something that can be trusted to be the title.
 */
final class UnusableTitleException extends RuntimeException
{
}
