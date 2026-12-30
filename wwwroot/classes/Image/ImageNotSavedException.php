<?php

declare(strict_types=1);

namespace PSN100\Image;

use RuntimeException;

/**
 * A picture could not be written to disk.
 */
final class ImageNotSavedException extends RuntimeException
{
}
