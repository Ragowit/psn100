<?php

declare(strict_types=1);

namespace PSN100;

final readonly class DatabaseConfig
{
    public function __construct(
        private string $host,
        private string $database,
        private string $user,
        #[\SensitiveParameter]
        private string $password,
    ) {
    }

    #[\NoDiscard]
    public static function createDefault(): self
    {
        return new self('', '', '', '');
    }

    /**
     * @param array<string, string> $config
     */
    #[\NoDiscard]
    public static function fromArray(array $config): self
    {
        return new self(
            (string) ($config['host'] ?? ''),
            (string) ($config['database'] ?? ''),
            (string) ($config['user'] ?? ''),
            (string) ($config['password'] ?? '')
        );
    }

    /**
     * @param array<string, string> $environment
     */
    #[\NoDiscard]
    public static function fromEnvironment(array $environment = []): self
    {
        return new self(
            self::readConfigValue('DB_HOST', $environment),
            self::readConfigValue('DB_NAME', $environment),
            self::readConfigValue('DB_USER', $environment),
            self::readConfigValue('DB_PASSWORD', $environment),
        );
    }

    public function isComplete(): bool
    {
        return $this->host !== ''
            && $this->database !== ''
            && $this->user !== ''
            && $this->password !== '';
    }

    /**
     * @param array<string, string> $environment
     */
    private static function readConfigValue(string $name, array $environment): string
    {
        $value = $environment[$name] ?? false;
        if (is_string($value)) {
            if ($name === 'DB_PASSWORD') {
                return $value;
            }

            $trimmed = trim($value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        $fallback = getenv($name);
        if (is_string($fallback)) {
            if ($name === 'DB_PASSWORD') {
                return $fallback;
            }

            $trimmedFallback = trim($fallback);
            if ($trimmedFallback !== '') {
                return $trimmedFallback;
            }
        }

        return '';
    }

    public function getDsn(): string
    {
        return sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            $this->host,
            $this->database
        );
    }

    public function getUser(): string
    {
        return $this->user;
    }

    public function getPassword(): string
    {
        return $this->password;
    }
}
