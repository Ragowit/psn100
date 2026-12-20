<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Looks up the IGDB games visitors named (by id or igdb.com URL) so the admin
 * queue can show the game's name and platforms next to the PSN title.
 */
final readonly class IgdbSubmissionResolver
{
    private const int BATCH_SIZE = 200;

    public function __construct(
        private IgdbClient $client,
        private IgdbSubmissionRepository $submissions,
    ) {
    }

    /**
     * @return int submissions looked up
     */
    public function resolvePending(): int
    {
        $pending = $this->submissions->findPendingLookups(self::BATCH_SIZE);
        if ($pending === []) {
            return 0;
        }

        $ids = [];
        $slugs = [];
        foreach ($pending as $reference) {
            if ($reference->id !== null) {
                $ids[$reference->id] = true;
            } elseif ($reference->slug !== null) {
                $slugs[$reference->slug] = true;
            }
        }

        $byId = [];
        $bySlug = [];
        $conditions = [];
        if ($ids !== []) {
            $conditions[] = 'id = (' . implode(',', array_keys($ids)) . ')';
        }
        if ($slugs !== []) {
            // Slugs are limited to [a-z0-9-] by IgdbReference, so quoting is safe.
            $conditions[] = 'slug = ("' . implode('","', array_keys($slugs)) . '")';
        }

        $rows = $this->client->query('games', sprintf(
            'fields name,slug,url,platforms.abbreviation,platforms.name; where %s; limit 500;',
            implode(' | ', $conditions)
        ));

        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $name = $row['name'] ?? null;
            if (!is_int($id) || !is_string($name)) {
                continue;
            }

            $game = [
                'id' => $id,
                'name' => $name,
                'url' => $this->url($row),
                'platforms' => $this->platforms($row['platforms'] ?? null),
            ];
            $byId[$id] = $game;
            if (is_string($row['slug'] ?? null)) {
                $bySlug[$row['slug']] = $game;
            }
        }

        foreach ($pending as $submissionId => $reference) {
            $game = $reference->id !== null
                ? ($byId[$reference->id] ?? null)
                : ($bySlug[(string) $reference->slug] ?? null);
            if ($game === null) {
                $this->submissions->markNotFound($submissionId);
                continue;
            }

            $this->submissions->markFound(
                $submissionId,
                $game['id'],
                $game['name'],
                $game['url'],
                $game['platforms']
            );
        }

        $this->submissions->clearReportsNamingTheLinkedGame();

        return count($pending);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function url(array $row): string
    {
        $url = $row['url'] ?? null;
        if (is_string($url) && str_starts_with($url, 'https://www.igdb.com/games/') && strlen($url) <= 255) {
            return $url;
        }

        $slug = $row['slug'] ?? null;

        return is_string($slug) && preg_match('/^[a-z0-9-]{1,200}$/', $slug) === 1
            ? 'https://www.igdb.com/games/' . $slug
            : '';
    }

    private function platforms(mixed $platforms): string
    {
        if (!is_array($platforms)) {
            return '';
        }

        $names = [];
        foreach ($platforms as $platform) {
            if (!is_array($platform)) {
                continue;
            }

            $name = $platform['abbreviation'] ?? $platform['name'] ?? null;
            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        sort($names);

        return implode(', ', array_unique($names));
    }
}
