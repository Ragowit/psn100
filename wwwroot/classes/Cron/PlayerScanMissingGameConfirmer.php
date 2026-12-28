<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\TrophyUser;
use Throwable;

/**
 * Asks PSN again for the player's game list before games missing from it are deleted here.
 *
 * Sony sometimes leaves out games that the player still has, but usually answers correctly again within
 * seconds. A game is therefore only gone when it is missing from every answer, and one of the answers is
 * read by another worker when possible, so a bad answer tied to one account or connection is not trusted.
 */
final readonly class PlayerScanMissingGameConfirmer
{
    /** Three answers spread over 45 seconds, which leaves room for the requests within a minute. */
    private const int ROUNDS = 3;
    private const int DELAY_SECONDS = 15;

    /** The round read by the other worker. The scanning worker reads the last one, after the longest wait. */
    private const int VERIFICATION_ROUND = 2;

    /** @param \Closure(int): mixed $sleeper */
    public function __construct(private \Closure $sleeper)
    {
    }

    /**
     * @param TrophyUser $user
     * @param callable(): PsnClient $verificationClientFactory
     * @param list<string> $missingGames
     * @return list<string> The games that were missing from every answer.
     * @throws Throwable When the scanning worker could not read the list. Nothing is confirmed then.
     */
    public function confirm(object $user, callable $verificationClientFactory, array $missingGames): array
    {
        for ($round = 1; $round <= self::ROUNDS && $missingGames !== []; $round++) {
            ($this->sleeper)(self::DELAY_SECONDS);

            $listedGames = $round === self::VERIFICATION_ROUND
                ? $this->fetchGamesWithOtherWorker($user, $verificationClientFactory)
                : $this->fetchGames($user);

            if ($listedGames === []) {
                // The player had games a moment ago, so an empty list says nothing about the missing ones.
                return [];
            }

            $missingGames = array_values(array_diff($missingGames, $listedGames));
        }

        return $missingGames;
    }

    /**
     * @param TrophyUser $user
     * @param callable(): PsnClient $verificationClientFactory
     * @return list<string>
     */
    private function fetchGamesWithOtherWorker(object $user, callable $verificationClientFactory): array
    {
        try {
            $verificationClient = $verificationClientFactory();

            return $this->fetchGames($verificationClient->user($user->accountId(), $user->onlineId()));
        } catch (Throwable) {
            // There may be no other worker, or the player may not share trophies with it.
            return $this->fetchGames($user);
        }
    }

    /**
     * @param TrophyUser $user
     * @return list<string>
     */
    private function fetchGames(object $user): array
    {
        $games = [];
        foreach ($user->trophyTitles() as $trophyTitle) {
            $games[] = $trophyTitle->npCommunicationId();
        }

        return $games;
    }
}
