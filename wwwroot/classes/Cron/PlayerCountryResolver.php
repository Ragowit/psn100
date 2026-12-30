<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayerCountryCode;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserProfile;

/**
 * Finds out which country a player's account was made in. That never changes, so Sony is only asked until it is known.
 */
final readonly class PlayerCountryResolver
{
    public function __construct(private PDO $database)
    {
    }

    #[\NoDiscard]
    public function resolve(PsnClient $client, UserProfile $profile): string
    {
        return $this->fetchStoredCountry($profile->accountId())
            ?? self::askSony($client, $profile->onlineId())
            ?? PlayerCountryCode::Unknown->value;
    }

    private function fetchStoredCountry(string $accountId): ?string
    {
        $query = $this->database->prepare('SELECT country FROM player WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
        $country = $query->fetchColumn();

        return PlayerCountryCode::isUnknown($country) ? null : PlayerCountryCode::normalize($country);
    }

    /**
     * A scan can do without the country, so no failure stops it. The next scan asks again.
     */
    private static function askSony(PsnClient $client, string $onlineId): ?string
    {
        try {
            $profile = new PsnPayload($client->profileByOnlineId($onlineId))->requiredObject('profile');
        } catch (PsnException) {
            return null;
        }

        // The account's technical name in base64. It ends with the country, as in "PlayerName@b1.se".
        $technicalName = trim((string) base64_decode($profile->string('npId'), true));

        return preg_match('/[a-z]{2}$/iD', $technicalName, $matches) === 1 ? strtolower($matches[0]) : null;
    }
}
