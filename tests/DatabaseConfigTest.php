<?php

declare(strict_types=1);

use PSN100\Database;
use PSN100\DatabaseConfig;
use PSN100\DatabaseConnectionException;

final class DatabaseConfigTest extends TestCase
{
    private const array VARIABLES = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];

    /** @var array<string, string|false> */
    private array $originalValues = [];

    #[\Override]
    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->originalValues[$name] = getenv($name);
        }

        $this->clearDatabaseEnvironment();
    }

    /**
     * The MySQL integration tests that run after this class read the same variables.
     */
    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->originalValues as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function testFromEnvironmentReadsValuesFromArray(): void
    {
        $config = DatabaseConfig::fromEnvironment([
            'DB_HOST' => 'db.example.test',
            'DB_NAME' => 'psn100',
            'DB_USER' => 'psn100',
            'DB_PASSWORD' => 'secret',
        ]);

        $this->assertTrue($config->isComplete());
        $this->assertSame('mysql:host=db.example.test;dbname=psn100;charset=utf8mb4', $config->getDsn());
        $this->assertSame('psn100', $config->getUser());
        $this->assertSame('secret', $config->getPassword());
    }

    public function testFromEnvironmentFallsBackToGetenvWhenArrayValueMissing(): void
    {
        putenv('DB_HOST=127.0.0.1');
        putenv('DB_NAME=psn100');
        putenv('DB_USER=psn100');
        putenv('DB_PASSWORD=psn100');

        $config = DatabaseConfig::fromEnvironment([]);

        $this->assertTrue($config->isComplete());
        $this->assertSame('127.0.0.1', $this->readPrivateProperty($config, 'host'));
    }

    public function testIsCompleteRequiresHostDatabaseUserAndPassword(): void
    {
        $missingDatabase = DatabaseConfig::fromEnvironment([
            'DB_HOST' => '127.0.0.1',
            'DB_NAME' => '',
            'DB_USER' => 'psn100',
            'DB_PASSWORD' => 'psn100',
        ]);

        $this->assertFalse($missingDatabase->isComplete());

        $missingPassword = DatabaseConfig::fromEnvironment([
            'DB_HOST' => '127.0.0.1',
            'DB_NAME' => 'psn100',
            'DB_USER' => 'psn100',
            'DB_PASSWORD' => '',
        ]);

        $this->assertFalse($missingPassword->isComplete());
    }

    public function testFromEnvironmentPreservesExactDbPasswordValue(): void
    {
        $config = DatabaseConfig::fromEnvironment([
            'DB_HOST' => '127.0.0.1',
            'DB_NAME' => 'psn100',
            'DB_USER' => 'psn100',
            'DB_PASSWORD' => '  secret-password  ',
        ]);

        $this->assertTrue($config->isComplete());
        $this->assertSame('  secret-password  ', $config->getPassword());
    }

    public function testDatabaseConstructorThrowsWhenPasswordIsMissing(): void
    {
        try {
            new Database(DatabaseConfig::fromEnvironment([
                'DB_HOST' => '127.0.0.1',
                'DB_NAME' => 'psn100',
                'DB_USER' => 'psn100',
                'DB_PASSWORD' => '',
            ]));
            $this->fail('Expected DatabaseConnectionException for missing DB_PASSWORD.');
        } catch (DatabaseConnectionException $exception) {
            $this->assertStringContainsString('Database connection is not configured', $exception->getMessage());
            $this->assertStringContainsString('DB_PASSWORD', $exception->getMessage());
        }
    }

    public function testDatabaseConstructorThrowsWhenConfigurationIsIncomplete(): void
    {
        try {
            new Database(DatabaseConfig::fromEnvironment([
                'DB_HOST' => '',
                'DB_NAME' => '',
                'DB_USER' => '',
                'DB_PASSWORD' => '',
            ]));
            $this->fail('Expected DatabaseConnectionException for incomplete configuration.');
        } catch (DatabaseConnectionException $exception) {
            $this->assertStringContainsString('Database connection is not configured', $exception->getMessage());
            $this->assertStringContainsString('DB_HOST', $exception->getMessage());
        }
    }

    private function readPrivateProperty(DatabaseConfig $config, string $property): string
    {
        $reflection = new ReflectionClass($config);
        $propertyReflection = $reflection->getProperty($property);

        return (string) $propertyReflection->getValue($config);
    }

    public function testFromEnvironmentReadsMissingValuesFromEnvFile(): void
    {
        $this->clearDatabaseEnvironment();
        $file = $this->writeEnvFile(
            "# psn100 database\nDB_HOST=localhost \nDB_NAME=psn100_database\nDB_USER=app\n"
            . "DB_PASSWORD= p@ss=word#1 \r\nOTHER=ignored\n"
        );

        try {
            $config = DatabaseConfig::fromEnvironment(['DB_HOST' => 'db.from.env'], $file);
        } finally {
            unlink($file);
        }

        $this->assertTrue($config->isComplete());
        $this->assertSame('mysql:host=db.from.env;dbname=psn100_database;charset=utf8mb4', $config->getDsn());
        $this->assertSame('app', $config->getUser());
        $this->assertSame(' p@ss=word#1 ', $config->getPassword(), 'The password is taken exactly as written.');
    }

    public function testEnvFileIsFoundThroughEnvironmentVariable(): void
    {
        $this->clearDatabaseEnvironment();
        $file = $this->writeEnvFile("DB_HOST=h\nDB_NAME=n\nDB_USER=u\nDB_PASSWORD=p\n");
        putenv('PSN100_DATABASE_ENV_FILE=' . $file);

        try {
            $config = DatabaseConfig::fromEnvironment();
        } finally {
            putenv('PSN100_DATABASE_ENV_FILE');
            unlink($file);
        }

        $this->assertTrue($config->isComplete());
        $this->assertSame('p', $config->getPassword());
    }

    public function testMissingEnvFileLeavesConfigurationIncomplete(): void
    {
        $this->clearDatabaseEnvironment();

        $config = DatabaseConfig::fromEnvironment([], sys_get_temp_dir() . '/psn100-missing-' . bin2hex(random_bytes(4)));

        $this->assertFalse($config->isComplete());
    }

    private function clearDatabaseEnvironment(): void
    {
        foreach (self::VARIABLES as $name) {
            putenv($name);
        }
    }

    private function writeEnvFile(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'psn100-db-env-');
        if ($file === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }
        file_put_contents($file, $contents);

        return $file;
    }
}
