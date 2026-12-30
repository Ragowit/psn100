<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AvatarSize;
use PSN100\Image\ImageDirectory;
use PSN100\Image\ImageDownloader;
use PSN100\Image\PerceptualHash;
use PSN100\PlayStation\UserProfile;

/**
 * Downloads the avatars of the players. The same picture under several addresses is stored once, and
 * psn100_avatars remembers which file belongs to which address.
 */
final readonly class PlayerAvatarSynchronizer
{
    private const string FOLDER = 'avatar/';

    /**
     * Extensions that may be written to the public avatar directory.
     */
    private const array ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    /** Two avatars that differ by no more than this are the same picture. */
    private const int MAX_DISTANCE = 10;

    public function __construct(
        private PDO $database,
        private ImageDownloader $downloader = new ImageDownloader(),
        private ImageDirectory $images = new ImageDirectory(),
    ) {
    }

    /**
     * @return string The avatar's file name, or an empty string when the player has none that can be downloaded.
     */
    public function synchronizeFromPsnUser(UserProfile $user): string
    {
        $avatarUrls = $user->avatarUrls();

        foreach (AvatarSize::preferenceOrder() as $size) {
            $avatarUrl = $avatarUrls[$size->value] ?? '';
            if ($avatarUrl === '') {
                continue;
            }

            $filename = $this->findKnownAvatarFilename($avatarUrl) ?? $this->downloadAvatar($size, $avatarUrl);
            if ($filename !== null) {
                return $filename;
            }
        }

        return '';
    }

    private function findKnownAvatarFilename(string $avatarUrl): ?string
    {
        $query = $this->database->prepare(
            'SELECT md5_hash, extension FROM psn100_avatars WHERE avatar_url = :avatar_url'
        );
        $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
        $query->execute();
        $result = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($result)) {
            return null;
        }

        return $result['md5_hash'] . '.' . $result['extension'];
    }

    private function downloadAvatar(AvatarSize $size, string $avatarUrl): ?string
    {
        $extension = self::extensionFromUrl($avatarUrl);
        $contents = $extension === null ? null : $this->downloader->download($avatarUrl);
        $hash = $contents === null ? null : PerceptualHash::calculate($contents);

        if ($extension === null || $contents === null || $hash === null) {
            return null;
        }

        $hash = $this->findSimilarHash($hash) ?? $hash;
        $filename = $hash . '.' . $extension;

        if (!$this->images->contains(self::FOLDER . $filename)) {
            $this->images->write(self::FOLDER . $filename, $contents);
        }

        $query = $this->database->prepare(
            'INSERT INTO psn100_avatars(size, avatar_url, md5_hash, extension)
            VALUES(:size, :avatar_url, :md5_hash, :extension)'
        );
        $query->bindValue(':size', $size->value, PDO::PARAM_STR);
        $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
        $query->bindValue(':md5_hash', $hash, PDO::PARAM_STR);
        $query->bindValue(':extension', $extension, PDO::PARAM_STR);
        $query->execute();

        return $filename;
    }

    private function findSimilarHash(string $hash): ?string
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT md5_hash FROM psn100_avatars WHERE md5_hash IS NOT NULL'
        );
        $query->execute();

        /** @var list<string> $knownHashes */
        $knownHashes = $query->fetchAll(PDO::FETCH_COLUMN);

        return array_find(
            $knownHashes,
            static fn (string $knownHash): bool => PerceptualHash::distance($hash, $knownHash) <= self::MAX_DISTANCE,
        );
    }

    /**
     * Returns the lower-case extension of the URL path, or null when it is not an
     * allowed image extension.
     */
    private static function extensionFromUrl(string $url): ?string
    {
        $extension = (\Uri\WhatWg\Url::parse($url)?->getPath() ?? '')
            |> (fn (string $path): string => pathinfo($path, PATHINFO_EXTENSION))
            |> strtolower(...);

        return in_array($extension, self::ALLOWED_EXTENSIONS, true) ? $extension : null;
    }
}
