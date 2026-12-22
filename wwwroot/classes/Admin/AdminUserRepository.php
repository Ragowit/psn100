<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;

final readonly class AdminUserRepository
{
    private const string SQL_ADMIN_COUNT = <<<'SQL'
        SELECT
            COUNT(*)
        FROM
            admin_user
        SQL;
    private const string SQL_PASSWORD_HASH_BY_USERNAME = <<<'SQL'
        SELECT
            password_hash
        FROM
            admin_user
        WHERE
            username = :username
        LIMIT 1
        SQL;

    public function __construct(private PDO $database)
    {
    }

    #[\NoDiscard('Check whether any admin account exists before treating the install as configured.')]
    public function hasAnyAdmin(): bool
    {
        $statement = $this->database->prepare(self::SQL_ADMIN_COUNT);
        $statement->execute();

        return (int) $statement->fetchColumn() > 0;
    }

    #[\NoDiscard('The credential verification result must be checked before granting admin access.')]
    public function verifyCredentials(string $username, #[\SensitiveParameter] string $password): bool
    {
        if ($username === '' || $password === '') {
            return false;
        }

        $statement = $this->database->prepare(self::SQL_PASSWORD_HASH_BY_USERNAME);
        $statement->bindValue(':username', $username, PDO::PARAM_STR);
        $statement->execute();

        $passwordHash = $statement->fetchColumn();
        if ($passwordHash === false) {
            return false;
        }

        return password_verify($password, (string) $passwordHash);
    }
}
