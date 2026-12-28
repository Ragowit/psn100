<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Exception;
use PDO;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\TrophyIconUrl;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use RuntimeException;
use Throwable;

/**
 * PSN lookups and worker authentication used during admin game rescans.
 *
 * Extracted from GameRescanService so rescan orchestration stays separate from
 * database title resolution and PlayStation API player discovery.
 */
final readonly class GameRescanPsnAccessor
{
    private const string ORIGINAL_GAME_PREFIX = 'NPWR';
    private const int LOGIN_RETRY_DELAY_SECONDS = 300;
    private const int ACCESSIBLE_PLAYER_PROBE_BATCH_SIZE = 100;
    private const int MAX_TITLE_ATTEMPTS = 3;
    private const int TITLE_RETRY_DELAY_SECONDS = 2;
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /** @param \Closure(int): mixed $sleeper */
    public function __construct(
        private PDO $database,
        private PlayStationWorkerAuthenticator $workerAuthenticator,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    public function getGameNpCommunicationId(int $gameId): string
    {
        $query = $this->database->prepare('SELECT np_communication_id FROM trophy_title WHERE id = :id');
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $npCommunicationId = $query->fetchColumn();
        if ($npCommunicationId === false) {
            throw new RuntimeException('Unable to find the specified game.');
        }

        return (string) $npCommunicationId;
    }

    public function isOriginalGame(string $npCommunicationId): bool
    {
        return str_starts_with($npCommunicationId, self::ORIGINAL_GAME_PREFIX);
    }

    /**
     * @param callable(int, Throwable): void|null $onLoginFailure
     */
    public function loginToWorker(?callable $onLoginFailure = null): PsnClient
    {
        return PsnClient::fromLogin($this->workerAuthenticator->authenticateWithRetry(
            self::LOGIN_RETRY_DELAY_SECONDS,
            $onLoginFailure,
        ));
    }

    /**
     * @param PsnClient $client
     * @return TrophyUser|null
     */
    public function findAccessibleUserWithGame(object $client, string $npCommunicationId): ?object
    {
        // Page owners in batches (idx_npcid_lupdate serves the sort) so popular
        // titles do not hold one unbounded result set open, while still scanning
        // past clusters of recent private profiles until a public owner is found.
        $offset = 0;

        while (true) {
            $query = $this->database->prepare(
                'SELECT account_id
                FROM trophy_title_player ttp
                JOIN player p USING(account_id)
                WHERE ttp.np_communication_id = :np_communication_id
                ORDER BY ttp.last_updated_date DESC, ttp.account_id DESC
                LIMIT ' . self::ACCESSIBLE_PLAYER_PROBE_BATCH_SIZE . ' OFFSET ' . $offset
            );
            $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
            $query->execute();

            $batchCount = 0;
            while (($accountId = $query->fetchColumn()) !== false) {
                $batchCount++;
                $user = $client->user((string) $accountId);

                try {
                    $user->trophySummary();

                    return $user;
                } catch (Exception) {
                    // Player probably private, try next player.
                }
            }

            if ($batchCount < self::ACCESSIBLE_PLAYER_PROBE_BATCH_SIZE) {
                return null;
            }

            $offset += self::ACCESSIBLE_PLAYER_PROBE_BATCH_SIZE;
        }
    }

    /**
     * Sony sometimes fills a title's entry with another game's data. The icon gives it away, and a
     * new request usually returns the right data. A rescan writes the entry to the catalog without
     * comparing it with another worker's answer, so an entry that stays wrong is never returned.
     *
     * @param TrophyUser $user
     * @return UserTrophyTitle|null
     * @throws RuntimeException When every answer had another game's data.
     */
    public function findTrophyTitleForUser(object $user, string $npCommunicationId): ?object
    {
        $attempt = 1;

        while (true) {
            $trophyTitle = $this->fetchTrophyTitle($user, $npCommunicationId);
            $otherOwner = $trophyTitle === null
                ? null
                : TrophyIconUrl::findOtherOwner($trophyTitle->iconUrl(), $npCommunicationId);

            if ($otherOwner === null) {
                return $trophyTitle;
            }

            if ($attempt >= self::MAX_TITLE_ATTEMPTS) {
                throw new RuntimeException(sprintf(
                    'Sony returned data from %s for this game (%s) %d times in a row. Nothing was changed. '
                    . 'Please try again later.',
                    $otherOwner,
                    $npCommunicationId,
                    $attempt,
                ));
            }

            $attempt++;
            ($this->sleeper)(self::TITLE_RETRY_DELAY_SECONDS);
        }
    }

    /**
     * @param TrophyUser $user
     * @return UserTrophyTitle|null
     */
    private function fetchTrophyTitle(object $user, string $npCommunicationId): ?object
    {
        foreach ($user->trophyTitles() as $trophyTitle) {
            if ($trophyTitle->npCommunicationId() === $npCommunicationId) {
                return $trophyTitle;
            }
        }

        return null;
    }
}
