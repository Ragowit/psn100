<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Turns PSN trophy list names into IGDB search terms and comparable keys.
 *
 * Trophy list names carry marks and tags IGDB names don't ("™", "(PS4)",
 * "Trophies"), so both sides are reduced to lower-case letters and digits
 * before an exact comparison.
 */
final class IgdbTitleName
{
    /** Trailing "(PS4)", "[EU]", "(English)" and similar tags. */
    private const string TRAILING_TAG = '/\s*[(\[]\s*(?:ps\s?vita|vita|ps\s?vr\s?2?|ps[345](?:\s*[&\/,]\s*ps[345])*'
        . '|eu|na|us|jp|jpn|asia|asian|english|chinese|korean|japanese|en|zh|ko|ja)\s*[)\]]\s*$/iu';

    private const string TRAILING_TROPHIES = '/\s+(?:trophies|trophy\s+set)\s*$/iu';

    /**
     * The trophy list name without marks and trailing tags, for IGDB's search.
     */
    #[\NoDiscard]
    public static function searchTerm(string $name): string
    {
        $name = strtr($name, [
            '™' => '',
            '®' => '',
            '©' => '',
            '’' => "'",
            '‘' => "'",
            '“' => '"',
            '”' => '"',
            '–' => '-',
            '—' => '-',
        ]);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name);

        do {
            $before = $name;
            $name = (string) preg_replace(self::TRAILING_TAG, '', $name);
            $name = (string) preg_replace(self::TRAILING_TROPHIES, '', $name);
        } while ($name !== $before);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    /**
     * Lower-case letters and digits separated by single spaces, so "Marvel's
     * Spider-Man™" and "Marvel's Spider-Man" compare equal.
     */
    #[\NoDiscard]
    public static function key(string $name): string
    {
        $name = self::searchTerm($name);
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($name, \Normalizer::FORM_KD);
            if (is_string($decomposed)) {
                $name = (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        }

        $name = mb_strtolower($name, 'UTF-8');
        $name = str_replace('&', ' and ', $name);
        $name = (string) preg_replace("/['`]/u", '', $name);
        $name = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);

        return trim($name);
    }
}
