<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Twitch application credentials for the IGDB API.
 *
 * Read from IGDB_CLIENT_ID and IGDB_CLIENT_SECRET. Only the IGDB cron job
 * needs them; the website reads IGDB data from local tables.
 */
final readonly class IgdbConfig
{
    public function __construct(
        private string $clientId,
        #[\SensitiveParameter]
        private string $clientSecret,
    ) {
    }

    /**
     * @param array<string, string> $environment
     */
    #[\NoDiscard]
    public static function fromEnvironment(array $environment = []): self
    {
        return new self(
            self::readValue('IGDB_CLIENT_ID', $environment),
            self::readValue('IGDB_CLIENT_SECRET', $environment),
        );
    }

    public function isComplete(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getClientSecret(): string
    {
        return $this->clientSecret;
    }

    /**
     * @param array<string, string> $environment
     */
    private static function readValue(string $name, array $environment): string
    {
        $value = $environment[$name] ?? getenv($name);

        return is_string($value) ? trim($value) : '';
    }
}
