<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\CommaSeparatedValues;
use PSN100\Platform;
use Tustin\PlayStation\Model\Trophy\UserTrophyTitle;

/**
 * Title metadata taken from the trophy groups payload that two workers agreed on.
 *
 * The title entry in a player's trophy list comes from a single request, and PSN
 * sometimes fills it with another game's detail, icon and set version. The catalog is
 * therefore written from this object and never from the list entry.
 */
final readonly class VerifiedTrophyTitle
{
    /**
     * @param list<string> $platforms
     */
    public function __construct(
        public string $npCommunicationId,
        public string $name,
        public string $detail,
        public string $iconUrl,
        public string $setVersion,
        public array $platforms,
    ) {
    }

    /**
     * @param array<string, mixed> $trophyData
     * @return self|null Null when the payload lacks metadata every title must have.
     */
    #[\NoDiscard]
    public static function fromTrophyData(string $npCommunicationId, array $trophyData): ?self
    {
        $title = $trophyData['trophyTitle'] ?? null;
        if (!is_array($title)) {
            return null;
        }

        $name = self::stringField($title, 'trophyTitleName');
        $iconUrl = self::stringField($title, 'trophyTitleIconUrl');
        $setVersion = self::stringField($title, 'trophySetVersion');
        $platforms = self::parsePlatforms(self::stringField($title, 'trophyTitlePlatform'));

        if (trim($name) === '' || trim($iconUrl) === '' || trim($setVersion) === '' || $platforms === []) {
            return null;
        }

        return new self(
            $npCommunicationId,
            $name,
            // PS5 titles have no detail.
            self::stringField($title, 'trophyTitleDetail'),
            $iconUrl,
            $setVersion,
            $platforms,
        );
    }

    /**
     * Describes how a player's list entry deviates from the verified metadata.
     *
     * @param UserTrophyTitle $listedTitle
     * @return list<string>
     */
    public function describeDifferences(object $listedTitle): array
    {
        return TrophyPayloadDifference::describe(
            [
                'name' => $this->name,
                'detail' => $this->detail,
                'iconUrl' => $this->iconUrl,
                'setVersion' => $this->setVersion,
            ],
            [
                'name' => $listedTitle->name(),
                'detail' => $listedTitle->detail(),
                'iconUrl' => $listedTitle->iconUrl(),
                'setVersion' => $listedTitle->trophySetVersion(),
            ],
        );
    }

    /**
     * @return list<string>
     */
    private static function parsePlatforms(string $platforms): array
    {
        return array_map(
            static fn (string $platform): string => $platform === 'PSPC' ? Platform::Pc->label() : $platform,
            array_values(CommaSeparatedValues::parseUppercaseTrimmed($platforms)),
        );
    }

    /**
     * @param array<array-key, mixed> $title
     */
    private static function stringField(array $title, string $field): string
    {
        $value = $title[$field] ?? null;

        return is_string($value) ? $value : '';
    }
}
