<?php

declare(strict_types=1);

namespace PSN100\Cron;

use AvatarSize;
use ImageHashCalculator;
use PDO;

require_once __DIR__ . '/../ImageHashCalculator.php';
require_once __DIR__ . '/../AvatarSize.php';

/**
 * Downloads PSN profile avatars, deduplicates them via perceptual hash, and caches
 * filenames in psn100_avatars.
 *
 * Encapsulates avatar filesystem and catalog logic that was previously embedded in
 * PlayerScanProfileSynchronizer.
 */
final readonly class PlayerAvatarSynchronizer
{
    public function __construct(
        private PDO $database,
        private ImageHashCalculator $imageHashCalculator,
        private string $avatarStorageDirectory = '/home/psn100/public_html/img/avatar/',
    ) {
    }

    public function synchronizeFromPsnUser(object $user): string
    {
        $avatarUrls = $user->avatarUrls();
        $avatarFilename = '';

        foreach (AvatarSize::preferenceOrder() as $size) {
            $avatarUrl = $avatarUrls[$size->value];

            $query = $this->database->prepare(
                'SELECT md5_hash, extension FROM psn100_avatars WHERE avatar_url = :avatar_url'
            );
            $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
            $query->execute();
            $result = $query->fetch();

            if (!$result) {
                $avatarContents = @file_get_contents($avatarUrl);
                if ($avatarContents === false) {
                    continue;
                }

                $newPHash = $this->imageHashCalculator->calculatePHash($avatarContents);
                if ($newPHash === null) {
                    continue;
                }

                $query = $this->database->prepare('SELECT DISTINCT md5_hash FROM psn100_avatars');
                $query->execute();
                $existingPHashes = $query->fetchAll(PDO::FETCH_COLUMN);

                $matchedPHash = array_find(
                    $existingPHashes,
                    fn (mixed $existingPHash): bool => is_string($existingPHash)
                        && $this->imageHashCalculator->getHammingDistance($newPHash, $existingPHash) <= 10
                );

                if (is_string($matchedPHash)) {
                    $newPHash = $matchedPHash;
                }

                $extension = (\Uri\WhatWg\Url::parse($avatarUrl)?->getPath() ?? '')
                    |> (fn (string $path): string => pathinfo($path, PATHINFO_EXTENSION))
                    |> strtolower(...);
                $avatarFilename = $newPHash . '.' . $extension;
                $avatarPath = $this->avatarStorageDirectory . $avatarFilename;

                if (!file_exists($avatarPath)) {
                    file_put_contents($avatarPath, $avatarContents);
                }

                $query = $this->database->prepare(
                    'INSERT INTO psn100_avatars(size, avatar_url, md5_hash, extension)
                    VALUES(:size, :avatar_url, :md5_hash, :extension)'
                );
                $query->bindValue(':size', $size->value, PDO::PARAM_STR);
                $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
                $query->bindValue(':md5_hash', $newPHash, PDO::PARAM_STR);
                $query->bindValue(':extension', $extension, PDO::PARAM_STR);
                $query->execute();
            } else {
                $avatarFilename = $result['md5_hash'] . '.' . $result['extension'];
            }

            break;
        }

        return $avatarFilename;
    }
}
