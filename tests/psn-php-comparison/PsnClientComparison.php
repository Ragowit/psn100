<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophy;
use PSN100\PlayStation\UserTrophyTitle;
use Tustin\Haste\Exception\AccessDeniedHttpException;
use Tustin\Haste\Exception\NotFoundHttpException;
use Tustin\Haste\Exception\UnauthorizedHttpException;
use Tustin\PlayStation\Client;
use Tustin\PlayStation\Model\Trophy\Trophy;
use Tustin\PlayStation\Model\Trophy\UserTrophyTitle as PsnPhpTrophyTitle;
use Tustin\PlayStation\Model\User;

/**
 * Reads the same trophies and profiles with tustin/psn-php and with our own client, and measures both.
 */
final class PsnClientComparison
{
    private const string ERROR = 'HTTP ';

    /** @var array<string, array<string, array{seconds: list<float>, requests: list<int>, memory: list<int>}>> */
    private array $measurements = [];

    /** @var list<string> */
    private array $differences = [];

    /** @var array<string, int> Number of refused requests by step, client and status. */
    private array $errors = [];

    /**
     * @param Closure(): int $psnPhpRequests Number of requests psn-php has sent so far.
     * @param Closure(): int $ownRequests Number of requests our client has sent so far.
     */
    public function __construct(
        private readonly Closure $psnPhpRequests,
        private readonly Closure $ownRequests,
    ) {
    }

    /**
     * @param list<string> $npCommunicationIds Titles whose trophies are read.
     */
    public function compare(User $psnPhpUser, TrophyUser $ownUser, array $npCommunicationIds, int $rounds): void
    {
        // Open both connections first, so neither client is charged for the other's handshake.
        self::readSummary($psnPhpUser);
        self::readSummary($ownUser);

        for ($round = 0; $round < $rounds; $round++) {
            $this->compareStep('summary', $round, self::readSummary(...), $psnPhpUser, $ownUser);
            $this->compareStep('title list', $round, self::readTitles(...), $psnPhpUser, $ownUser);
            $this->compareStep(
                'trophies',
                $round,
                static fn (object $user): array => self::readTrophies($user, $npCommunicationIds),
                $psnPhpUser,
                $ownUser,
            );
        }
    }

    /**
     * Reads what the scanner needs about each player before it reads any trophies.
     *
     * @param array<string, string> $onlineIds Players by account ID.
     */
    public function compareProfiles(Client $psnPhp, PsnClient $own, array $onlineIds, int $rounds): void
    {
        $steps = [
            'profile' => self::readProfiles(...),
            'name lookup' => self::readNameLookups(...),
            'search' => self::readSearches(...),
        ];

        // Open the connections first, as above.
        foreach ([$psnPhp, $own] as $client) {
            $first = array_slice($onlineIds, 0, 1, true);
            self::readProfiles($client, $first);
            self::readNameLookups($client, $first);
        }

        foreach ($steps as $step => $read) {
            for ($round = 0; $round < $rounds; $round++) {
                $this->compareStep(
                    $step,
                    $round,
                    static fn (object $client): array => $read($client, $onlineIds),
                    $psnPhp,
                    $own,
                );
            }
        }
    }

    /**
     * Prints a table and the differences.
     *
     * @return bool True when the results are the same and our client is not worse.
     */
    public function report(): bool
    {
        $isAsGood = $this->differences === [];
        printf("%-12s %-8s %10s %10s %10s\n", 'step', 'client', 'ms', 'requests', 'peak KB');

        foreach ($this->measurements as $step => $clients) {
            $medians = [];
            foreach ($clients as $client => $measured) {
                $medians[$client] = [
                    'ms' => self::median($measured['seconds']) * 1000,
                    'requests' => self::median($measured['requests']),
                    'memory' => self::median($measured['memory']) / 1024,
                ];
                printf("%-12s %-8s %10.1f %10d %10d\n", $step, $client, ...array_values($medians[$client]));
            }

            // Timings vary a little between runs. Requests and memory do not.
            $isAsGood = $isAsGood
                && $medians['own']['requests'] <= $medians['psn-php']['requests']
                && $medians['own']['memory'] <= $medians['psn-php']['memory'] * 1.1 + 64
                && $medians['own']['ms'] <= $medians['psn-php']['ms'] * 1.25 + 10;
        }

        foreach ($this->errors as $error => $count) {
            printf("refused: %s, %d times\n", $error, $count);
        }

        printf("differences: %d\n", count($this->differences));
        foreach (array_slice($this->differences, 0, 20) as $difference) {
            echo '  ', $difference, "\n";
        }

        return $isAsGood;
    }

    /**
     * @param Closure(object): array<array-key, mixed> $read
     */
    private function compareStep(string $step, int $round, Closure $read, object $psnPhp, object $own): void
    {
        $results = [];
        $sources = ['psn-php' => $psnPhp, 'own' => $own];

        // Take turns going first, in case Sony answers a repeated question faster.
        foreach ($round % 2 === 0 ? $sources : array_reverse($sources) as $client => $source) {
            $countRequests = $client === 'own' ? $this->ownRequests : $this->psnPhpRequests;
            gc_collect_cycles();
            $requestsBefore = $countRequests();
            memory_reset_peak_usage();
            $memoryBefore = memory_get_usage();
            $startedAt = hrtime(true);
            $results[$client] = $read($source);
            $this->measurements[$step][$client]['seconds'][] = (hrtime(true) - $startedAt) / 1e9;
            $this->measurements[$step][$client]['memory'][] = memory_get_peak_usage() - $memoryBefore;
            $this->measurements[$step][$client]['requests'][] = $countRequests() - $requestsBefore;
        }

        foreach ($results as $client => $result) {
            foreach ($result as $value) {
                if (is_string($value) && str_starts_with($value, self::ERROR)) {
                    $error = "{$step}, {$client}: {$value}";
                    $this->errors[$error] = ($this->errors[$error] ?? 0) + 1;
                }
            }
        }

        foreach (array_keys($results['psn-php'] + $results['own']) as $key) {
            $expected = $results['psn-php'][$key] ?? null;
            $actual = $results['own'][$key] ?? null;

            if ($expected !== $actual) {
                $this->differences[] = sprintf(
                    '%s %s: psn-php %s, own %s',
                    $step,
                    $key,
                    mb_strimwidth((string) json_encode($expected, JSON_UNESCAPED_SLASHES), 0, 300, '…'),
                    mb_strimwidth((string) json_encode($actual, JSON_UNESCAPED_SLASHES), 0, 300, '…'),
                );
            }
        }
    }

    /**
     * @param array<array-key, string> $onlineIds
     * @return array<array-key, mixed>
     */
    private static function readProfiles(Client|PsnClient $client, array $onlineIds): array
    {
        $profiles = [];
        foreach (array_keys($onlineIds) as $accountId) {
            $accountId = (string) $accountId;
            $profiles[$accountId] = self::resultOrError(static function () use ($client, $accountId): array {
                $user = $client instanceof PsnClient
                    ? $client->userProfile($accountId)
                    : $client->users()->find($accountId);

                return [
                    $user->onlineId(),
                    $user->accountId(),
                    $user->aboutMe(),
                    $user->hasPlus(),
                    $user->avatarUrls(),
                ];
            });
        }

        return $profiles;
    }

    /**
     * @param array<array-key, string> $onlineIds
     * @return array<array-key, mixed>
     */
    private static function readNameLookups(Client|PsnClient $client, array $onlineIds): array
    {
        $profiles = [];
        foreach ($onlineIds as $onlineId) {
            $profiles[$onlineId] = self::resultOrError(
                static fn (): mixed => $client instanceof PsnClient
                    ? $client->profileByOnlineId($onlineId)
                    : json_decode((string) json_encode($client->get(
                        'https://us-prof.np.community.playstation.net/userProfile/v1/users/'
                            . rawurlencode($onlineId) . '/profile2',
                        ['fields' => 'accountId,onlineId,currentOnlineId,npId'],
                        ['content-type' => 'application/json'],
                    )), true),
            );
        }

        return $profiles;
    }

    /**
     * Reads the country of each player, as PlayerCountryResolver does.
     *
     * @param array<array-key, string> $onlineIds
     * @return array<array-key, mixed>
     */
    private static function readSearches(Client|PsnClient $client, array $onlineIds): array
    {
        $countries = [];
        foreach ($onlineIds as $onlineId) {
            $countries[$onlineId] = self::resultOrError(
                static fn (): string => self::findCountry($client, $onlineId),
            );
        }

        return $countries;
    }

    private static function findCountry(Client|PsnClient $client, string $onlineId): string
    {
        if ($client instanceof PsnClient) {
            foreach ($client->searchPlayers($onlineId) as $player) {
                if (strcasecmp($player->onlineId, $onlineId) === 0) {
                    return $player->country;
                }
            }

            return 'not found';
        }

        $position = 0;
        foreach ($client->users()->search($onlineId) as $player) {
            if (strcasecmp($player->onlineId(), $onlineId) === 0) {
                return (string) $player->country();
            }

            if (++$position >= 50) {
                break;
            }
        }

        return 'not found';
    }

    /**
     * A refusal is a result too: both clients should get the same one.
     */
    private static function resultOrError(Closure $read): mixed
    {
        try {
            return $read();
        } catch (UnauthorizedHttpException) {
            return self::ERROR . '401';
        } catch (AccessDeniedHttpException) {
            return self::ERROR . '403';
        } catch (NotFoundHttpException) {
            return self::ERROR . '404';
        } catch (PsnApiException $exception) {
            return self::ERROR . $exception->getCode();
        }
    }

    /**
     * @param User|TrophyUser $user
     * @return array<string, int>
     */
    private static function readSummary(object $user): array
    {
        $summary = $user->trophySummary();

        return [
            'level' => $summary->level(),
            'bronze' => $summary->bronze(),
            'silver' => $summary->silver(),
            'gold' => $summary->gold(),
            'platinum' => $summary->platinum(),
        ];
    }

    /**
     * Holds all title objects at once, as the scanner does.
     *
     * @param User|TrophyUser $user
     * @return array<string, list<string>>
     */
    private static function readTitles(object $user): array
    {
        $titles = [];
        foreach (iterator_to_array($user->trophyTitles(), false) as $title) {
            $platforms = $user instanceof User
                ? array_map(static fn (?UnitEnum $platform): string => $platform->value ?? '?', $title->platform())
                : $title->platforms();
            $titles[$title->npCommunicationId()] = [
                $title->name(),
                $title->detail(),
                $title->iconUrl(),
                $title->trophySetVersion(),
                $title->lastUpdatedDateTime(),
                implode(',', $platforms),
            ];
        }

        return $titles;
    }

    /**
     * Reads what PlayerScanTrophyProgressSynchronizer reads. Trophy ids are unique within a title.
     *
     * @param User|TrophyUser $user
     * @param list<string> $npCommunicationIds
     * @return array<string, list<bool|string>>
     */
    private static function readTrophies(object $user, array $npCommunicationIds): array
    {
        $trophies = [];
        foreach ($user->trophyTitles() as $title) {
            if (!in_array($title->npCommunicationId(), $npCommunicationIds, true)) {
                continue;
            }

            foreach (self::trophiesOf($title) as $trophy) {
                $key = $title->npCommunicationId() . '/' . $trophy->id();
                // The clone is how the scanner read it with psn-php, which loses the player's
                // data when it looks up a missing progress value.
                $progress = (clone $trophy)->progress();
                $trophies[$key] = [$trophy->earned(), $progress];

                if ($trophy->earned()) {
                    $trophies[$key][] = $trophy->earnedDateTime();
                }
            }
        }

        return $trophies;
    }

    /**
     * psn-php has to ask for one trophy group at a time.
     *
     * @return iterable<Trophy|UserTrophy>
     */
    private static function trophiesOf(PsnPhpTrophyTitle|UserTrophyTitle $title): iterable
    {
        if ($title instanceof UserTrophyTitle) {
            return yield from $title->trophies();
        }

        foreach ($title->trophyGroups() as $group) {
            foreach ($group->trophies() as $trophy) {
                yield $trophy;
            }
        }
    }

    /**
     * @param list<int|float> $values
     */
    private static function median(array $values): int|float
    {
        sort($values);

        return $values[intdiv(count($values), 2)];
    }
}
