<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use Closure;
use DateInterval;
use DateTimeImmutable;
use PSN100\CommaSeparatedValues;
use PSN100\Psn100Logger;

/**
 * Links trophy lists to IGDB games when the match is safe: exactly one IGDB
 * game (main game, remake, remaster, port or standalone expansion, not an
 * edition) carries the list's name, or one of its alternative names, on one
 * of the list's PlayStation platforms.
 *
 * Anything less certain is left for admins and visitors. A game an admin
 * ruled out for a list is never linked to it automatically.
 */
final readonly class IgdbAutoMatcher
{
    private const int BATCH_SIZE = 200;

    /** IGDB multiquery accepts up to 10 queries per request. */
    private const int QUERIES_PER_REQUEST = 10;

    private const int RESULTS_PER_QUERY = 50;

    /** How long to wait before trying a list without a safe match again. */
    private const string RETRY_INTERVAL = 'P30D';

    /** IGDB game types that can stand for a whole trophy list. */
    private const array ALLOWED_GAME_TYPES = [
        0, // main game
        4, // standalone expansion
        8, // remake
        9, // remaster
        10, // expanded game
        11, // port
    ];

    /** @var Closure(): DateTimeImmutable */
    private Closure $clock;

    /**
     * @param (Closure(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        private IgdbClient $client,
        private IgdbMatchRepository $matches,
        private IgdbLinkRepository $links,
        private IgdbRejectionRepository $rejections,
        private ?Psn100Logger $logger = null,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn(): DateTimeImmutable => new DateTimeImmutable('now');
    }

    /**
     * @return int lists linked
     */
    public function matchDue(): int
    {
        $now = ($this->clock)();
        $due = $this->matches->findDue(self::BATCH_SIZE, $now->sub(new DateInterval(self::RETRY_INTERVAL)));

        $linked = 0;
        foreach (array_chunk($due, self::QUERIES_PER_REQUEST) as $chunk) {
            $linked += $this->matchChunk($chunk, $now);
        }

        return $linked;
    }

    /**
     * @param list<IgdbMatchCandidate> $chunk
     */
    private function matchChunk(array $chunk, DateTimeImmutable $now): int
    {
        $queries = [];
        $searchable = [];
        foreach ($chunk as $index => $candidate) {
            $platformIds = $this->platformIds($candidate->platforms);
            $term = IgdbTitleName::searchTerm($candidate->name);
            if ($platformIds === [] || IgdbTitleName::key($term) === '') {
                $this->matches->record($candidate->npCommunicationId, IgdbMatchResult::NoMatch, 0, $now);
                continue;
            }

            $searchable[$index] = $platformIds;
            $queries[] = sprintf(
                'query games "m%d" { search "%s"; fields name,alternative_names.name,platforms,game_type,'
                . 'version_parent; where platforms = (%s); limit %d; };',
                $index,
                $this->escape($term),
                implode(',', $platformIds),
                self::RESULTS_PER_QUERY
            );
        }

        if ($queries === []) {
            return 0;
        }

        try {
            $parts = $this->client->query('multiquery', implode("\n", $queries));
        } catch (IgdbApiException $exception) {
            if ($exception->getCode() !== 400) {
                throw $exception;
            }

            // IGDB refused the query itself (e.g. a name it can't parse). Retrying
            // won't help, so try these lists again after the retry interval.
            $this->logger?->log('IGDB automatic match skipped ' . count($searchable) . ' lists: '
                . $exception->getMessage());
            foreach (array_keys($searchable) as $index) {
                $this->matches->record($chunk[$index]->npCommunicationId, IgdbMatchResult::NoMatch, 0, $now);
            }

            return 0;
        }

        $resultsByIndex = [];
        foreach ($parts as $part) {
            $name = $part['name'] ?? null;
            $result = $part['result'] ?? null;
            if (is_string($name) && preg_match('/^m(\d+)$/', $name, $matches) === 1 && is_array($result)) {
                $resultsByIndex[(int) $matches[1]] = $result;
            }
        }

        $linked = 0;
        foreach ($searchable as $index => $platformIds) {
            $candidate = $chunk[$index];
            $games = $resultsByIndex[$index] ?? [];
            $gameIds = $this->exactMatches($candidate->name, $platformIds, $games);
            // A full page may hide another game with the same name, so it is never a safe match.
            $result = $gameIds !== [] && count($games) >= self::RESULTS_PER_QUERY
                ? IgdbMatchResult::Ambiguous
                : $this->decide($candidate, $gameIds);
            $this->matches->record($candidate->npCommunicationId, $result, count($gameIds), $now);
            if ($result === IgdbMatchResult::Linked) {
                $linked++;
            }
        }

        return $linked;
    }

    /**
     * @param list<int> $gameIds
     */
    private function decide(IgdbMatchCandidate $candidate, array $gameIds): IgdbMatchResult
    {
        if ($gameIds === []) {
            return IgdbMatchResult::NoMatch;
        }

        if (count($gameIds) > 1) {
            return IgdbMatchResult::Ambiguous;
        }

        if ($this->rejections->isRejected($candidate->npCommunicationId, $gameIds[0])) {
            return IgdbMatchResult::Rejected;
        }

        if (!$this->links->insertIfUnclaimed($candidate->npCommunicationId, $gameIds[0], IgdbLinkSource::Automatic)) {
            // Linked or suggested by someone else since the list was picked; theirs stands.
            return IgdbMatchResult::NoMatch;
        }

        return IgdbMatchResult::Linked;
    }

    /**
     * IGDB games whose name or alternative name equals the list's name and
     * that are on one of its platforms.
     *
     * @param list<int> $platformIds
     * @param array<mixed> $games
     * @return list<int>
     */
    private function exactMatches(string $listName, array $platformIds, array $games): array
    {
        $key = IgdbTitleName::key($listName);
        $ids = [];

        foreach ($games as $game) {
            if (!is_array($game) || !is_int($game['id'] ?? null) || !is_string($game['name'] ?? null)) {
                continue;
            }

            if (($game['version_parent'] ?? null) !== null) {
                continue;
            }

            $gameType = $game['game_type'] ?? null;
            if (is_int($gameType) && !in_array($gameType, self::ALLOWED_GAME_TYPES, true)) {
                continue;
            }

            $gamePlatforms = is_array($game['platforms'] ?? null) ? $game['platforms'] : [];
            if (array_intersect($platformIds, $gamePlatforms) === []) {
                continue;
            }

            $names = [$game['name']];
            foreach (is_array($game['alternative_names'] ?? null) ? $game['alternative_names'] : [] as $alternative) {
                if (is_array($alternative) && is_string($alternative['name'] ?? null)) {
                    $names[] = $alternative['name'];
                }
            }

            foreach ($names as $name) {
                if (IgdbTitleName::key($name) === $key) {
                    $ids[$game['id']] = true;
                    break;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @return list<int>
     */
    private function platformIds(string $platforms): array
    {
        $ids = [];
        foreach (CommaSeparatedValues::parseUppercaseTrimmed($platforms) as $label) {
            foreach (IgdbPlatform::idsForLabel($label) as $id) {
                $ids[$id] = true;
            }
        }

        return array_keys($ids);
    }

    private function escape(string $term): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $term);
    }
}
