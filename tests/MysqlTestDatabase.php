<?php

declare(strict_types=1);

/**
 * A throwaway MySQL database with the real schema from database/psn100.sql.
 *
 * The scan and merge code uses MySQL-only statements (row aliases in ON DUPLICATE KEY UPDATE,
 * multi-table UPDATE) that the SQLite fixtures of the other tests cannot run. Set
 * PSN100_INTEGRATION_TEST_DB=1 and DB_HOST, DB_USER and DB_PASSWORD to test them; CI does.
 */
final class MysqlTestDatabase
{
    private const string ENABLED_ENVIRONMENT_VARIABLE = 'PSN100_INTEGRATION_TEST_DB';

    private const string SCHEMA_FILE = __DIR__ . '/../database/psn100.sql';

    private static ?PDO $connection = null;

    #[\NoDiscard]
    public static function isEnabled(): bool
    {
        return getenv(self::ENABLED_ENVIRONMENT_VARIABLE) === '1';
    }

    /**
     * An empty database, shared by all tests of the run. Null when the integration tests are not
     * enabled. An enabled but unreachable MySQL throws, so CI cannot pass without running them.
     */
    #[\NoDiscard]
    public static function connect(): ?PDO
    {
        return self::isEnabled() ? self::connectToEmptyDatabase() : null;
    }

    #[\NoDiscard]
    public static function connectToEmptyDatabase(): PDO
    {
        if (self::$connection === null) {
            self::$connection = self::createDatabase();

            return self::$connection;
        }

        self::deleteAllRows(self::$connection);

        return self::$connection;
    }

    /**
     * Another connection to the database that connect() returned, to test transactions side by side.
     *
     * @template T of PDO
     * @param class-string<T> $class
     * @return T
     */
    #[\NoDiscard]
    public static function openSecondConnection(string $class = PDO::class): PDO
    {
        $connection = self::openConnection($class);
        $connection->exec('USE ' . self::$connection?->query('SELECT DATABASE()')->fetchColumn());

        return $connection;
    }

    /**
     * What a PHP process needs to have in its environment to use the database that connect() returned.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public static function processEnvironment(): array
    {
        return [
            ...getenv(),
            'DB_HOST' => self::environment('DB_HOST', '127.0.0.1'),
            'DB_USER' => self::environment('DB_USER', 'psn100'),
            'DB_PASSWORD' => self::environment('DB_PASSWORD', 'psn100'),
            'DB_NAME' => (string) self::$connection?->query('SELECT DATABASE()')->fetchColumn(),
        ];
    }

    /**
     * @template T of PDO
     * @param class-string<T> $class
     * @return T
     */
    private static function openConnection(string $class = PDO::class): PDO
    {
        return new $class(
            sprintf('mysql:host=%s;charset=utf8mb4', self::environment('DB_HOST', '127.0.0.1')),
            self::environment('DB_USER', 'psn100'),
            self::environment('DB_PASSWORD', 'psn100'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }

    private static function createDatabase(): PDO
    {
        $connection = self::openConnection();

        $name = 'psn100_it_' . bin2hex(random_bytes(4));
        $connection->exec("CREATE DATABASE {$name} CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        register_shutdown_function(static fn (): int|false => $connection->exec("DROP DATABASE {$name}"));
        $connection->exec("USE {$name}");
        self::importSchema($connection);

        return $connection;
    }

    private static function importSchema(PDO $connection): void
    {
        $schema = file_get_contents(self::SCHEMA_FILE);
        if ($schema === false) {
            throw new RuntimeException('Unable to read ' . self::SCHEMA_FILE);
        }

        $statement = $connection->query($schema);

        // An error in a later statement is only raised when its result is fetched.
        while ($statement->nextRowset()) {
            continue;
        }

        // The file sets a mode for the import that accepts almost anything.
        $connection->exec('SET SESSION sql_mode = DEFAULT');
    }

    private static function deleteAllRows(PDO $connection): void
    {
        $tables = $connection
            ->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")
            ->fetchAll(PDO::FETCH_COLUMN);

        $connection->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $connection->exec("DELETE FROM `{$table}`");
        }
        $connection->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private static function environment(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }
}
