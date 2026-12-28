<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerCountryCode;

/**
 * Resolves and persists player country codes during PSN profile scans.
 *
 * Encapsulates npId decoding, stored-country lookup and country persistence that were
 * previously embedded in PlayerScanProfileSynchronizer.
 */
final readonly class PlayerCountryResolver
{
    public function __construct(
        private PDO $database,
    ) {
    }

    public function extractCountryFromNpId(mixed $npId): ?string
    {
        if (!is_string($npId) || $npId === '') {
            return null;
        }

        $decoded = base64_decode($npId, true);
        if ($decoded === false || $decoded === '') {
            return null;
        }

        $trimmed = trim($decoded);
        if ($trimmed === '') {
            return null;
        }

        if (strlen($trimmed) < 2) {
            return null;
        }

        return substr($trimmed, -2) |> strtolower(...);
    }

    public function resolveCountry(
        string $accountId,
        ?string $countryFromNpId = null,
    ): string {
        $country = $countryFromNpId;

        if ($country === null || PlayerCountryCode::isUnknown($country)) {
            $storedCountry = $this->fetchStoredCountryByAccountId($accountId);

            if (is_string($storedCountry) && $storedCountry !== '') {
                $country = $storedCountry;
            } else {
                $country = PlayerCountryCode::Unknown->value;
            }
        } else {
            $this->updatePlayerCountry($accountId, $country);
        }

        return PlayerCountryCode::orUnknown($country);
    }

    public function fetchStoredCountryByAccountId(string $accountId): ?string
    {
        $query = $this->database->prepare('SELECT country FROM player WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $country = $query->fetchColumn();

        if (!is_string($country) || $country === '') {
            return null;
        }

        return $country;
    }

    public function updatePlayerCountry(string $accountId, string $country): void
    {
        $query = $this->database->prepare(
            'UPDATE player SET country = :country WHERE account_id = :account_id'
        );
        $query->bindValue(':country', strtolower($country), PDO::PARAM_STR);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }
}
