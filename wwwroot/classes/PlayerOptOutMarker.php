<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The instruction a player can write in the About Me text of their PSN profile.
 *
 * Only the owner of a PSN account can edit that text, so it also proves ownership.
 */
enum PlayerOptOutMarker: string
{
    case OptOut = 'PSN100 OPTOUT';
    case OptIn = 'PSN100 OPTIN';

    private const string PATTERN
        = '/(?<![\p{L}\p{N}])PSN\s*100[\s:_-]*OPT[\s_-]*(IN|OUT)(?![\p{L}\p{N}])/iu';

    /**
     * Case, spacing and hyphens don't matter. When both are present the player is
     * opted out, which is the choice that shares the least.
     */
    #[\NoDiscard]
    public static function fromAboutMe(string $aboutMe): ?self
    {
        $matchCount = preg_match_all(self::PATTERN, $aboutMe, $matches);

        if ($matchCount === false || $matchCount === 0) {
            return null;
        }

        $words = array_map(strtoupper(...), $matches[1]);

        return in_array('OUT', $words, true) ? self::OptOut : self::OptIn;
    }
}
