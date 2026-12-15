<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class Psn100Logger
{
    public function __construct(private PDO $database)
    {
    }

    public function log(string $message): void
    {
        $statement = $this->database->prepare(
            'INSERT INTO log (message) VALUES (:message)'
        );
        $statement->bindValue(':message', $message, PDO::PARAM_STR);
        $statement->execute();
    }
}
