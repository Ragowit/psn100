<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Picks the PlayStation Store page of a game from an IGDB games row. IGDB keeps it in two
 * places: websites with type 23 ("Playstation") and external_games with source 36
 * ("PlayStation Store US"). Websites win; within each, the lowest id wins. The locale
 * ("/en-us") is removed, e.g. https://store.playstation.com/concept/204538.
 *
 * A game without a store page of its own borrows one from a bundle it is part of (lowest bundle
 * id first): Assassin's Creed Brotherhood's PS4 remaster is only sold in The Ezio Collection.
 */
final readonly class IgdbStoreLink
{
    public const int WEBSITE_TYPE_PLAYSTATION = 23;

    public const int EXTERNAL_SOURCE_PLAYSTATION_STORE_US = 36;

    public const string FIELDS = 'websites.type,websites.url,external_games.external_game_source,external_games.url,'
        . 'bundles.websites.type,bundles.websites.url,'
        . 'bundles.external_games.external_game_source,bundles.external_games.url';

    private const string STORE_HOST = 'store.playstation.com';

    private const int MAX_LENGTH = 255;

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function playStationStoreUrl(array $row): ?string
    {
        $own = self::ownPlayStationStoreUrl($row);
        if ($own !== null) {
            return $own;
        }

        $bundles = is_array($row['bundles'] ?? null) ? array_filter($row['bundles'], is_array(...)) : [];
        usort(
            $bundles,
            static fn(array $a, array $b): int => (is_int($a['id'] ?? null) ? $a['id'] : PHP_INT_MAX)
                <=> (is_int($b['id'] ?? null) ? $b['id'] : PHP_INT_MAX)
        );
        foreach ($bundles as $bundle) {
            $url = self::ownPlayStationStoreUrl($bundle);
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $row
     */
    private static function ownPlayStationStoreUrl(array $row): ?string
    {
        $candidates = [
            ...self::urls($row['websites'] ?? null, 'type', self::WEBSITE_TYPE_PLAYSTATION),
            ...self::urls(
                $row['external_games'] ?? null,
                'external_game_source',
                self::EXTERNAL_SOURCE_PLAYSTATION_STORE_US
            ),
        ];

        foreach ($candidates as $candidate) {
            $url = self::normalize($candidate);
            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    /**
     * Keeps only links to a page on store.playstation.com, rebuilt as https from host and path
     * without the locale, so a query string, fragment, port or user info from IGDB never reaches
     * our pages.
     */
    #[\NoDiscard]
    public static function normalize(string $url): ?string
    {
        $uri = \Uri\Rfc3986\Uri::parse(trim($url));
        if ($uri === null) {
            return null;
        }

        $scheme = strtolower($uri->getScheme() ?? '');
        $host = strtolower($uri->getHost() ?? '');
        $path = $uri->getPath();
        if (
            !in_array($scheme, ['https', 'http'], true)
            || $host !== self::STORE_HOST
            || $uri->getPort() !== null
            || $uri->getUserInfo() !== null
            || preg_match('#^(/[A-Za-z0-9._~%-]+)+/?$#', $path) !== 1
        ) {
            return null;
        }

        // IGDB links to the US store (/en-us/...). Without the locale the store picks the visitor's own.
        $path = preg_replace('#^/[A-Za-z]{2}-[A-Za-z]{2}(?=/|$)#', '', rtrim($path, '/')) ?? '';
        if (preg_match('#^(/[A-Za-z0-9._~%-]+)+$#', $path) !== 1) {
            return null;
        }

        $normalized = 'https://' . self::STORE_HOST . $path;

        return strlen($normalized) <= self::MAX_LENGTH ? $normalized : null;
    }

    /**
     * @return list<string> urls of the items whose $typeField is $type, in id order
     */
    private static function urls(mixed $items, string $typeField, int $type): array
    {
        if (!is_array($items)) {
            return [];
        }

        $urls = [];
        foreach ($items as $item) {
            if (!is_array($item) || ($item[$typeField] ?? null) !== $type || !is_string($item['url'] ?? null)) {
                continue;
            }

            $id = is_int($item['id'] ?? null) ? $item['id'] : PHP_INT_MAX;
            $urls[] = [$id, $item['url']];
        }

        usort($urls, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return array_map(static fn(array $entry): string => $entry[1], $urls);
    }
}
