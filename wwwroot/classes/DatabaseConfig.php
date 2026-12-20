<?php

declare(strict_types=1);

namespace PSN100;

final readonly class DatabaseConfig
{
    /**
     * Read when DB_* are not in the environment, so php-fpm and cron share one
     * root-owned file instead of credentials in the code. Override the path
     * with PSN100_DATABASE_ENV_FILE.
     */
    public const string DEFAULT_ENV_FILE = '/etc/psn100/database.env';

    private const array KEYS = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];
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
     * Reads DB_HOST, DB_NAME, DB_USER and DB_PASSWORD from $environment, then
     * getenv(), then the env file (one KEY=value per line, value taken as is).
     *
     * @param array<string, string> $environment
     * @param string|null $envFile null: PSN100_DATABASE_ENV_FILE or DEFAULT_ENV_FILE
     */
    #[\NoDiscard]
    public static function fromEnvironment(array $environment = [], ?string $envFile = null): self
    {
        $values = [];
        foreach (self::KEYS as $key) {
            $values[$key] = self::readConfigValue($key, $environment);
        }

        if (in_array('', $values, true)) {
            $fileValues = self::readEnvFile($envFile ?? self::resolveEnvFile());
            foreach (self::KEYS as $key) {
                if ($values[$key] === '') {
                    $values[$key] = self::normalize($key, $fileValues[$key] ?? '');
                }
            }
        }

        return new self($values['DB_HOST'], $values['DB_NAME'], $values['DB_USER'], $values['DB_PASSWORD']);
    }

    private static function resolveEnvFile(): string
    {
        $path = getenv('PSN100_DATABASE_ENV_FILE');

        return is_string($path) && trim($path) !== '' ? trim($path) : self::DEFAULT_ENV_FILE;
    }

    /**
     * A missing or unreadable file (or one outside open_basedir) counts as empty;
     * Database then reports the configuration as missing.
     *
     * @return array<string, string>
     */
    private static function readEnvFile(string $path): array
    {
        set_error_handler(static fn(): bool => true);
        try {
            $contents = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        } finally {
            restore_error_handler();
        }

        if (!is_string($contents)) {
            return [];
        }

        $values = [];
        foreach (preg_split('/\R/', $contents) ?: [] as $line) {
            if ($line === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }

            $separator = strpos($line, '=');
            if ($separator === false) {
                continue;
            }

            $key = trim(substr($line, 0, $separator));
            if (in_array($key, self::KEYS, true)) {
                $values[$key] = substr($line, $separator + 1);
            }
        }

        return $values;
    }

    private static function normalize(string $name, string $value): string
    {
        return $name === 'DB_PASSWORD' ? $value : trim($value);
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
