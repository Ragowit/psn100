<?php

declare(strict_types=1);

namespace PSN100\GameName;

use PDO;
use PSN100\Igdb\IgdbTitleName;

/**
 * Writes Sony's name of a game the way the site does: without the words about a trophy set, with ": " and " - "
 * between its parts, and in title case.
 */
final readonly class GameNameFormatter
{
    private const array CHARACTERS = [
        '™' => '',
        '®' => '',
        '©' => '',
        '’' => "'",
        '‘' => "'",
        '´' => "'",
        '`' => "'",
        '“' => '"',
        '”' => '"',
        '–' => '-',
        '—' => '-',
        '―' => '-',
        '〜' => '~',
    ];

    /** "Trophy Set - ", "Trophies for " and the like. */
    private const string TROPHIES_FIRST = '/^(?:the\s+)?troph(?:y|ies)\s*(?:(?:set|collection)\b)?+'
        . '\s*(?:(?:of|for)\b)?+[\s:\-]*(?=\S)/iu';

    /** " Trophies", " - The Trophies", " Trophy Set." and the like, also right after a word: KijutsuRiderTrophies. */
    private const string TROPHIES_LAST = '/(?:(?<!\p{L})(?:(?:the|all)\s+)?|(?<=\p{Ll})(?-i:(?=T)))'
        . 'troph(?:y|ies|ys)\s*(?:set|pack|list|group|collection)?\.?$|\s*のトロフィー$|\s*トロフィー(?:セット)?$/iu';

    /** " PS5", " for PS5", " (PS Vita)", " PS5 ASIA" and the like. */
    private const string PLATFORM_LAST = '/(?:\s+for)?\s+(?:PS[345]|\((?:PS[345]|PS\s?Vita|Vita)\))'
        . '(?:\s+(?:ASIA|EU|JP|NA|US))?$/iu';

    /** Lower case in the middle of a name, according to APA. */
    private const array SMALL_WORDS = [
        'a', 'an', 'the',
        'and', 'but', 'or', 'nor', 'for',
        'as', 'at', 'by', 'in', 'of', 'on', 'per', 'to', 'via', 'off',
        'vs',
    ];

    /** Words that end with a dot, which otherwise is removed from the end of a name. */
    private const string ABBREVIATION_LAST = '/\b(?:\p{L}\.\p{L}|Bros|Co|Corp|Inc|Jr|Ltd|Sr)\.$/iu';

    /** The letters of Chinese, Japanese and Korean. */
    private const string EAST_ASIAN = '\p{Han}\p{Hangul}\p{Hiragana}\p{Katakana}';

    /** A word after one of these starts with a capital. */
    private const string SENTENCE_END = '/[!?.]/';

    private const string ROMAN_NUMERAL = '/^M{0,3}(?:CM|CD|D?C{0,3})(?:XC|XL|L?X{0,3})(?:IX|IV|V?I{0,3})$/';

    public function __construct(private KnownNames $knownNames)
    {
    }

    /**
     * With the names that the site has right now.
     */
    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(KnownNames::fromDatabase($database));
    }

    #[\NoDiscard]
    public function format(string $name): string
    {
        return $name
            |> self::toSingleLine(...)
            |> self::simplifyCharacters(...)
            |> self::removeTrophySet(...)
            |> $this->addSeparators(...)
            |> $this->capitalizeParts(...);
    }

    /**
     * Writes the name as IGDB does, where people have put in the separators that Sony's name often lacks. A name that
     * has other words on IGDB stays, unless it is in Chinese, Japanese or Korean. Then it becomes the one on IGDB.
     */
    #[\NoDiscard]
    public function adoptIgdbName(string $name, string $igdbName): string
    {
        $igdbName = $igdbName
            |> self::toSingleLine(...)
            |> self::simplifyCharacters(...)
            |> self::spaceSeparators(...);

        if (preg_match('/[' . self::EAST_ASIAN . ']/u', $name) === 1) {
            return self::joinParts(self::splitParts($igdbName));
        }

        $isBetter = IgdbTitleName::key($name) === IgdbTitleName::key($igdbName)
            && count(self::splitParts($igdbName)) >= count(self::splitParts($name));

        return $isBetter ? $this->capitalizeParts($igdbName, true) : $name;
    }

    /**
     * Collapses line breaks, tabs and repeated spaces into single spaces.
     */
    #[\NoDiscard]
    public static function toSingleLine(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    private static function simplifyCharacters(string $name): string
    {
        $name = strtr($name, self::CHARACTERS);

        // Full-width letters, and characters such as Ⅲ and …, get the plain ones that they stand for.
        return trim(\Normalizer::normalize($name, \Normalizer::FORM_KC) ?: $name);
    }

    private static function removeTrophySet(string $name): string
    {
        $name = self::remove(self::TROPHIES_FIRST, $name);

        do {
            $before = $name;
            $name = self::remove(self::TROPHIES_LAST, self::remove(self::PLATFORM_LAST, $name));
        } while ($name !== $before);

        $name = rtrim($name, ' -:_');

        return preg_match(self::ABBREVIATION_LAST, $name) === 1 ? $name : rtrim($name, '.');
    }

    /**
     * @return string the name as it was when nothing would be left of it
     */
    private static function remove(string $pattern, string $name): string
    {
        $rest = trim(preg_replace($pattern, '', $name, 1) ?? $name);

        return $rest === '' ? $name : $rest;
    }

    private function addSeparators(string $name): string
    {
        return (string) preg_replace('/\s*~\s*([^~]+?)\s*~$|\s+~\s+/u', ': $1', $name)
            |> self::spaceSeparators(...)
            |> $this->addSeparatorAfterSeries(...)
            |> $this->addSeparatorBeforeEdition(...);
    }

    private static function spaceSeparators(string $name): string
    {
        $name = (string) preg_replace('/\s*:\s*/u', ': ', $name);

        return trim((string) preg_replace('/\s+-\s*|\s*-\s+/u', ' - ', $name));
    }

    private function addSeparatorAfterSeries(string $name): string
    {
        $words = explode(' ', $name);

        for ($length = min(6, count($words) - 1); $length >= 2; $length--) {
            $start = implode(' ', array_slice($words, 0, $length));

            if (
                $words[$length] !== '-'
                && (preg_match('/^(?:\d+|[IVX]+|&|\+|and):?$/iu', $words[$length]) !== 1
                    || ctype_digit($words[$length - 1]))
                && $this->knownNames->haveSeparatorAfter($start)
            ) {
                return $start . ': ' . implode(' ', array_slice($words, $length));
            }
        }

        return $name;
    }

    private function addSeparatorBeforeEdition(string $name): string
    {
        $words = explode(' ', $name);
        $count = count($words);

        for ($length = min(4, $count - 1); $length >= 1; $length--) {
            $start = implode(' ', array_slice($words, 0, $count - $length));
            $end = implode(' ', array_slice($words, $count - $length));

            if (
                preg_match('/[:\-]$|\bthe$/i', $start) !== 1
                && ($length === 1 ? strcasecmp($end, 'Remastered') === 0 : $this->knownNames->haveSeparatorBefore($end))
            ) {
                return "{$start}: {$end}";
            }
        }

        return $name;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function splitParts(string $name): array
    {
        return preg_split('/: | - /', $name) ?: [$name];
    }

    /**
     * A colon is before a subtitle and a hyphen before the next part, which can have a subtitle of its own.
     *
     * @param non-empty-list<string> $parts
     */
    private static function joinParts(array $parts): string
    {
        $name = array_shift($parts);

        foreach ($parts as $index => $part) {
            $name .= ($index % 2 === 0 ? ': ' : ' - ') . $part;
        }

        return $name;
    }

    private function capitalizeParts(string $name, bool $trustsCapitals = false): string
    {
        return self::joinParts(array_map(
            fn (string $part): string => $this->capitalize($part, $trustsCapitals),
            self::splitParts($name)
        ));
    }

    private function capitalize(string $part, bool $trustsCapitals): string
    {
        // Where the rest is in small letters, a short word in capitals is an abbreviation.
        $hasSmallLetters = preg_match('/\p{Ll}/u', $part) === 1;
        $words = explode(' ', $part);
        $isFirst = true;

        foreach ($words as $index => $word) {
            if (preg_match('/^([^\p{L}\p{N}]*)([\p{L}\p{N}].*?)([^\p{L}\p{N}]*)$/u', $word, $matches) !== 1) {
                continue;
            }

            [, $before, $core, $after] = $matches;
            $isEdge = $isFirst || $index === array_key_last($words);
            $words[$index] = $before . match (true) {
                !$isEdge && in_array(mb_strtolower($core), self::SMALL_WORDS, true) => mb_strtolower($core),
                $trustsCapitals && mb_strtolower($core) !== $core => $core,
                default => $this->spellWord($core, $hasSmallLetters),
            } . $after;
            $isFirst = preg_match(self::SENTENCE_END, $after) === 1;
        }

        return implode(' ', $words);
    }

    private function spellWord(string $word, bool $hasSmallLetters): string
    {
        $isInCapitals = mb_strtoupper($word) === $word;
        $isInSmallLetters = mb_strtolower($word) === $word;

        return match (true) {
            preg_match('/^\d+(?:ST|ND|RD|TH)$/', $word) === 1 => strtolower($word),
            preg_match('/[\d.&' . self::EAST_ASIAN . ']/u', $word) === 1,
            !$isInCapitals && !$isInSmallLetters => $word,
            $isInCapitals => $this->knownNames->findSpelling($word) ?? match (true) {
                preg_match(self::ROMAN_NUMERAL, $word) === 1 => $word,
                $hasSmallLetters && mb_strlen($word) <= 3 => $word,
                default => mb_convert_case($word, MB_CASE_TITLE),
            },
            $isInSmallLetters && mb_strlen($word) === 1 && $word !== 'a' => $word,
            default => mb_convert_case($word, MB_CASE_TITLE),
        };
    }
}
