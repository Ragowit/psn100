<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PSN100\NpServiceName;
use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\PsnTitle;
use PSN100\PlayStation\TrophyIconUrl;

/**
 * Fetches titles from Sony.
 *
 * Now and then an answer is about another, often popular, game, or older than the answer it belongs with. A new
 * request usually gives the right one seconds later. A title is therefore asked for a few times before the caller
 * has to deal with it, and the catalog is only written from what two workers have got independently.
 *
 * All methods throw what PsnClient throws when Sony can't be reached or answers with an error.
 */
final readonly class TitleFetcher
{
    private const int MAX_ATTEMPTS = 3;

    private const int RETRY_DELAY_SECONDS = 2;

    private const int VERIFICATION_RETRY_DELAY_SECONDS = 5;

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
    }

    /**
     * @param string $npServiceName a value of NpServiceName
     * @throws UnusableTitleException When the two workers keep getting different titles, or one of them none.
     */
    public function fetchVerified(
        PsnClient $client,
        PsnClient $verificationClient,
        string $npCommunicationId,
        string $npServiceName,
    ): PsnTitle {
        for ($attempt = 1; true; $attempt++) {
            $title = $this->fetch($client, $npCommunicationId, $npServiceName);
            $verificationTitle = $this->fetch($verificationClient, $npCommunicationId, $npServiceName);

            if ($title->toArray() === $verificationTitle->toArray()) {
                return $title;
            }

            if ($attempt === self::MAX_ATTEMPTS) {
                throw new UnusableTitleException(sprintf(
                    'Two workers got different data for %s (%s). Differences in the last of %d attempts: %s. '
                    . 'Responses to the first worker: %s. Responses to the second worker: %s',
                    $title->name,
                    $npCommunicationId,
                    $attempt,
                    implode('; ', TitleDifference::describe($title->toArray(), $verificationTitle->toArray())),
                    $client->describeRecentResponses(),
                    $verificationClient->describeRecentResponses(),
                ));
            }

            ($this->sleeper)(self::VERIFICATION_RETRY_DELAY_SECONDS);
        }
    }

    /**
     * Sony's own answers, for a person to look at.
     *
     * @return array{array<array-key, mixed>, array<array-key, mixed>} the title with its groups, and the trophies
     */
    public function fetchAnswers(PsnClient $client, string $npCommunicationId, string $npServiceName): array
    {
        try {
            return self::request($client, $npCommunicationId, $npServiceName);
        } catch (PsnApiException $exception) {
            if ($exception->isTransient()) {
                throw $exception;
            }
        }

        // The platforms of a title do not always tell which service has it.
        $otherService = $npServiceName === NpServiceName::Trophy->value
            ? NpServiceName::Trophy2
            : NpServiceName::Trophy;

        try {
            return self::request($client, $npCommunicationId, $otherService->value);
        } catch (PsnApiException) {
            throw $exception;
        }
    }

    /**
     * An answer that only looks doubtful is good enough after the last attempt, or a peculiar title would block
     * the scan of everyone who plays it.
     */
    private function fetch(PsnClient $client, string $npCommunicationId, string $npServiceName): PsnTitle
    {
        for ($attempt = 1; true; $attempt++) {
            try {
                $title = $this->fetchOnce($client, $npCommunicationId, $npServiceName);

                if ($attempt === self::MAX_ATTEMPTS || !self::isDoubtful($title)) {
                    return $title;
                }
            } catch (UnusableTitleException $exception) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $exception;
                }
            }

            ($this->sleeper)(self::RETRY_DELAY_SECONDS);
        }
    }

    private function fetchOnce(PsnClient $client, string $npCommunicationId, string $npServiceName): PsnTitle
    {
        $answers = $this->fetchAnswers($client, $npCommunicationId, $npServiceName);

        try {
            $title = PsnTitle::fromAnswers($npCommunicationId, ...$answers);
        } catch (PsnInvalidResponseException $exception) {
            throw new UnusableTitleException(sprintf(
                'Sony did not give complete data for %s: %s',
                $npCommunicationId,
                $exception->getMessage(),
            ), previous: $exception);
        }

        foreach ($title->groups as $group) {
            foreach ($group->trophies as $trophy) {
                $owner = TrophyIconUrl::findOtherTrophySet($trophy->iconUrl, $npCommunicationId);

                if ($owner !== null) {
                    throw new UnusableTitleException(sprintf(
                        'Sony gave the trophies of %s for %s (%s).',
                        $owner,
                        $title->name,
                        $npCommunicationId,
                    ));
                }
            }
        }

        return $title;
    }

    private static function isDoubtful(PsnTitle $title): bool
    {
        $iconUrls = [$title->iconUrl];
        foreach ($title->groups as $group) {
            array_push($iconUrls, $group->iconUrl, ...array_column($group->trophies, 'iconUrl'));
        }

        return !$title->isComplete || array_any(
            $iconUrls,
            static fn (string $iconUrl): bool =>
                TrophyIconUrl::findOtherOwner($iconUrl, $title->npCommunicationId) !== null,
        );
    }

    /**
     * @return array{array<array-key, mixed>, array<array-key, mixed>}
     */
    private static function request(PsnClient $client, string $npCommunicationId, string $npServiceName): array
    {
        return [
            $client->titleGroups($npCommunicationId, $npServiceName),
            $client->titleTrophies($npCommunicationId, $npServiceName),
        ];
    }
}
