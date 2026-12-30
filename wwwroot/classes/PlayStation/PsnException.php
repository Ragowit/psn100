<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use Throwable;

/**
 * Sony did not give what was asked for.
 */
interface PsnException extends Throwable
{
    /**
     * True when the failure says nothing about the requested player or title, so the caller should wait and try
     * again: no answer arrived, our own token was rejected, or Sony was overloaded or broken.
     */
    public function isTransient(): bool;

    /**
     * True when Sony answered, but with a server error or something unreadable. isTransient() is true as well, but
     * the cause can be this very player or title, so a caller must not keep trying the same one.
     */
    public function isUnusableAnswer(): bool;
}
