<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * Sony's icon addresses contain the id of the title they belong to. That reveals an entry
 * that Sony has filled with another game's data.
 */
final readonly class TrophyIconUrl
{
    private const string NP_COMMUNICATION_ID_PATTERN = '~/(NP[A-Z0-9]{2}\d{5}_\d{2})[_/]~i';

    /** The folder of a PS3, PS4 or PS Vita title, named after the title and a hash of its trophy set. */
    private const string TROPHY_SET_PATTERN = '~/(NP[A-Z0-9]{2}\d{5}_\d{2})_~i';

    /**
     * @return string|null The other title's id, or null when the icon is the title's own or has no id.
     */
    #[\NoDiscard]
    public static function findOtherOwner(string $iconUrl, string $npCommunicationId): ?string
    {
        return self::findOther(self::NP_COMMUNICATION_ID_PATTERN, $iconUrl, $npCommunicationId);
    }

    /**
     * Like findOtherOwner(), but only for icons that nobody but their own title can have. For PS5 titles it is
     * not known for certain that they never share any.
     */
    #[\NoDiscard]
    public static function findOtherTrophySet(string $iconUrl, string $npCommunicationId): ?string
    {
        return self::findOther(self::TROPHY_SET_PATTERN, $iconUrl, $npCommunicationId);
    }

    private static function findOther(string $pattern, string $iconUrl, string $npCommunicationId): ?string
    {
        if (preg_match($pattern, $iconUrl, $matches) !== 1) {
            return null;
        }

        $owner = strtoupper($matches[1]);

        return $owner === strtoupper($npCommunicationId) ? null : $owner;
    }
}
