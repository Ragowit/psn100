<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * Sony answered with a success status but not with the data that was asked for.
 */
final class PsnInvalidResponseException extends RuntimeException
{
}
