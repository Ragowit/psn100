<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PSN100\Image\ImageDownloader;
use PSN100\Image\ImageNotSavedException;
use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;

/**
 * Finds the file that shows a title, a group, a trophy or a reward, and downloads it when that is needed.
 *
 * A picture that can't be downloaded or saved never stops an update. The one that is in use stays, or a
 * placeholder takes its place and the next scan of the title tries again.
 */
final readonly class TitlePictures
{
    /**
     * @param \Closure(string): void $log receives what went wrong
     */
    public function __construct(
        private ImageDownloader $downloader,
        private PsnImageResolver $images,
        private \Closure $log,
    ) {
    }

    /**
     * @param string $description which picture it is, for the log
     * @param string|null $storedFilename the file in use, or null when there is none yet
     * @param bool $mayHaveChanged false to only download a picture that is missing
     * @return string the file to use from now on, or PsnImageType::NO_FILE
     */
    public function resolve(
        PsnImageType $type,
        string $url,
        string $description,
        ?string $storedFilename,
        bool $mayHaveChanged,
    ): string {
        $currentFilename = $storedFilename !== null && $this->images->hasFile($type, $storedFilename)
            ? $storedFilename
            : PsnImageType::NO_FILE;

        if ($currentFilename !== PsnImageType::NO_FILE && !$mayHaveChanged) {
            return $currentFilename;
        }

        $contents = $this->downloader->download($url);

        try {
            $filename = $contents === null
                ? null
                : $this->images->store($type, $url, $contents, $storedFilename);
        } catch (ImageNotSavedException $exception) {
            ($this->log)(sprintf('Unable to save %s: %s', $description, $exception->getMessage()));

            return $currentFilename;
        }

        if ($filename !== null) {
            return $filename;
        }

        // Every scan of the title tries again when there is no picture, and one line about it is enough.
        if ($storedFilename !== PsnImageType::NO_FILE) {
            ($this->log)(sprintf('Unable to download %s from "%s".', $description, $url));
        }

        return $currentFilename;
    }
}
