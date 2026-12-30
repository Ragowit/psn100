<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use RuntimeException;

/**
 * Sony did not accept the credentials. Trying again only helps once an admin has replaced them.
 */
final class PsnLoginRejectedException extends RuntimeException implements PsnException
{
    #[\NoDiscard]
    #[\Override]
    public function isTransient(): bool
    {
        return false;
    }

    #[\NoDiscard]
    #[\Override]
    public function isUnusableAnswer(): bool
    {
        return false;
    }
}
