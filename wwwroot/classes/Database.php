<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOException;

class Database extends PDO
{
    private readonly DatabaseConfig $config;

    /**
     * @var array<int, mixed>
     */
    private readonly array $options;

    /**
     * @param array<int, mixed> $options
     */
    public function __construct(?DatabaseConfig $config = null, array $options = [])
    {
        $this->config = $config ?? DatabaseConfig::createDefault();
        $this->options = $this->resolveOptions($options);

        if (!$this->config->isComplete()) {
            throw new DatabaseConnectionException(self::buildMissingConfigurationMessage());
        }

        try {
            parent::__construct(
                $this->config->getDsn(),
                $this->config->getUser(),
                $this->config->getPassword(),
                $this->options
            );

            $this->configureSession();
        } catch (PDOException $exception) {
            throw new DatabaseConnectionException('Unable to connect to the database.', 0, $exception);
        }
    }

    /**
     * @param array<string, string> $environment
     */
    #[\NoDiscard]
    public static function fromEnvironment(array $environment = []): self
    {
        return new self(DatabaseConfig::fromEnvironment($environment));
    }

    public function getConfig(): DatabaseConfig
    {
        return $this->config;
    }

    /**
     * @return array<int, mixed>
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * @param array<int, mixed> $options
     * @return array<int, mixed>
     */
    private function resolveOptions(array $options): array
    {
        $defaultOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_PERSISTENT => false,
        ];

        return $options + $defaultOptions;
    }

    private function configureSession(): void
    {
        if ($this->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }

        try {
            $this->exec("SET SESSION optimizer_switch = 'with_clause=merged'");
        } catch (PDOException $exception) {
            // The optimizer switch is an optional hint; ignore failures so connections still succeed.
        }
    }

    private static function buildMissingConfigurationMessage(): string
    {
        return 'Database connection is not configured. Set DB_HOST, DB_NAME, DB_USER, and DB_PASSWORD '
            . 'environment variables. When using the PHP built-in server, pass -d variables_order=EGPCS '
            . 'or rely on getenv() by exporting the variables in your shell.';
    }
}
