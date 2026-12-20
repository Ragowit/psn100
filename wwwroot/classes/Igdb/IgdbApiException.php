<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use RuntimeException;

/**
 * An IGDB or Twitch request failed. For API answers the code is the HTTP status.
 */
final class IgdbApiException extends RuntimeException
{
}
