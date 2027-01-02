<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * Small copies of the pictures, for lists. Sony's new pictures have 512 pixels on each side and can take 300 kB, and a
 * page shows up to a hundred of them.
 *
 * The address of a thumbnail is that of its picture, with /thumbnail/ instead of /img/. No such files exist. The
 * thumbnails are made when somebody asks for them (ThumbnailResponse), and Cloudflare keeps them.
 */
final readonly class Thumbnail
{
    public const string FOLDER = '/thumbnail/';

    /** As wide as the pictures of PS4 games, so that only larger pictures lose any pixels. */
    private const int MAX_SIZE = 320;

    private const int QUALITY = 80;

    /**
     * @param string $picturePath such as "/img/trophy/0123456789abcdef0123456789abcdef.png"
     * @return string the address of its thumbnail. The placeholders for missing pictures don't have one.
     */
    #[\NoDiscard]
    public static function getPath(string $picturePath): string
    {
        return (string) preg_replace('#^/img/(?=[a-z]+/)#', self::FOLDER, $picturePath);
    }

    /**
     * @param string $contents of the picture's file
     * @return ?string a WebP picture, or null when GD can't read the file or wasn't built with WebP
     */
    #[\NoDiscard]
    public static function create(string $contents): ?string
    {
        $picture = function_exists('imagewebp') ? GdDecoder::decode($contents) : null;

        if ($picture === null) {
            return null;
        }

        $scale = min(1, self::MAX_SIZE / max(imagesx($picture), imagesy($picture)));
        $width = max(1, (int) round(imagesx($picture) * $scale));
        $height = max(1, (int) round(imagesy($picture) * $scale));
        $thumbnail = imagecreatetruecolor($width, $height);

        // Copy how transparent the pixels are, instead of drawing them on a black background.
        imagealphablending($thumbnail, false);
        imagecopyresampled(
            $thumbnail,
            $picture,
            0,
            0,
            0,
            0,
            $width,
            $height,
            imagesx($picture),
            imagesy($picture)
        );

        ob_start();
        imagewebp($thumbnail, null, self::QUALITY);

        return ob_get_clean() ?: null;
    }
}
