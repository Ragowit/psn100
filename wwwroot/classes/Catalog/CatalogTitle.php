<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PDO;
use PSN100\CommaSeparatedValues;
use PSN100\NpServiceName;

/**
 * A title in the catalog, with what it takes to ask Sony about it.
 */
final readonly class CatalogTitle
{
    /** The other titles are games that have been merged here. */
    private const string SONY_PREFIX = 'NPWR';

    public function __construct(
        public int $id,
        public string $name,
        public string $npCommunicationId,
        public NpServiceName $npServiceName,
    ) {
    }

    #[\NoDiscard]
    public static function find(PDO $database, int $id): ?self
    {
        $query = $database->prepare(
            'SELECT id, name, np_communication_id, platform FROM trophy_title WHERE id = :id'
        );
        $query->bindValue(':id', $id, PDO::PARAM_INT);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : new self(
            (int) $row['id'],
            (string) $row['name'],
            (string) $row['np_communication_id'],
            NpServiceName::preferForPlatformLabels(
                CommaSeparatedValues::parseUppercaseTrimmed((string) $row['platform'])
            ),
        );
    }

    public function isFromSony(): bool
    {
        return str_starts_with($this->npCommunicationId, self::SONY_PREFIX);
    }
}
