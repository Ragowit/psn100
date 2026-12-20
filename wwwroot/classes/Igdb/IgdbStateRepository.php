<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Small key/value store for the IGDB sync: the cached access token, the
 * times of the last incremental and full refresh, and the stored filter
 * values for /game (IgdbFilterOptionRepository).
 */
final readonly class IgdbStateRepository
{
    public const string ACCESS_TOKEN = 'access_token';
    public const string LAST_CHANGED_SYNC = 'last_changed_sync';
    public const string LAST_FULL_SYNC = 'last_full_sync';

    public function __construct(private PDO $database)
    {
    }

    public function get(string $name): ?string
    {
        $query = $this->database->prepare('SELECT `value` FROM igdb_state WHERE `name` = :name');
        $query->bindValue(':name', $name, PDO::PARAM_STR);
        $query->execute();

        $value = $query->fetchColumn();

        return is_string($value) ? $value : null;
    }

    /**
     * Replaces the value in one transaction, so readers never find it missing.
     */
    public function set(string $name, string $value): void
    {
        $ownTransaction = !$this->database->inTransaction();
        if ($ownTransaction) {
            $this->database->beginTransaction();
        }

        try {
            $this->delete($name);

            $query = $this->database->prepare('INSERT INTO igdb_state (`name`, `value`) VALUES (:name, :value)');
            $query->bindValue(':name', $name, PDO::PARAM_STR);
            $query->bindValue(':value', $value, PDO::PARAM_STR);
            $query->execute();

            if ($ownTransaction) {
                $this->database->commit();
            }
        } catch (Throwable $exception) {
            if ($ownTransaction) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    public function delete(string $name): void
    {
        $query = $this->database->prepare('DELETE FROM igdb_state WHERE `name` = :name');
        $query->bindValue(':name', $name, PDO::PARAM_STR);
        $query->execute();
    }

    public function getTime(string $name): ?DateTimeImmutable
    {
        $value = $this->get($name);
        if ($value === null || !ctype_digit($value)) {
            return null;
        }

        return new DateTimeImmutable('@' . $value)->setTimezone(new DateTimeZone('UTC'));
    }

    public function setTime(string $name, DateTimeImmutable $time): void
    {
        $this->set($name, (string) $time->getTimestamp());
    }
}
