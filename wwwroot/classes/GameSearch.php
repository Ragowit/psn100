<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;

/**
 * A search for games by their names, as SQL on trophy_title tt.
 *
 * Signs and spaces don't matter, so "spiderman" finds Spider-Man, and neither does the way a number is written, so
 * "final fantasy 7" finds Final Fantasy VII. Games that only have some of the words are found too, but come last.
 */
final readonly class GameSearch
{
    /** What doesn't matter in a name, as a regular expression for both PHP and MySQL. */
    private const string IGNORED = '\band\b|[^[:alnum:]]+';

    /** Shorter texts are looked for as they are written. Otherwise "gt" would find Big Tournament. */
    private const int MIN_LETTERS = 4;

    private const string NUMBER = '(?:\d+|[ivx]+)';

    private const array ROMAN_NUMERALS = [
        1 => 'i', 'ii', 'iii', 'iv', 'v', 'vi', 'vii', 'viii', 'ix', 'x',
        'xi', 'xii', 'xiii', 'xiv', 'xv', 'xvi', 'xvii', 'xviii', 'xix', 'xx',
    ];

    /** Whether the search finds a game. */
    public string $condition;

    /** What to order the games by to get the best matches first. */
    public string $order;

    /** @var array<string, string> */
    private array $parameters;

    public function __construct(string $text)
    {
        if ($text === '') {
            $this->condition = 'TRUE';
            $this->order = 'TRUE';
            $this->parameters = [];

            return;
        }

        $sameName = [];
        $sameStart = [];
        $sameWords = [];
        $parameters = [
            ':search_ignored' => self::IGNORED,
            ':search_any_word' => implode(' ', self::getWordsWithoutNumbers($text)),
        ];

        foreach (self::getSpellings($text) as $index => $spelling) {
            $pattern = addcslashes($spelling, '\\%_');
            $sameName[] = "tt.name LIKE :search_name_{$index}";
            $parameters[":search_name_{$index}"] = $pattern;
            $sameStart[] = "tt.name LIKE :search_start_{$index}";
            $parameters[":search_start_{$index}"] = "{$pattern}%";

            $words = self::getWords($spelling);
            $letters = mb_str_split(implode('', $words));

            if (count($letters) < self::MIN_LETTERS) {
                $sameWords[] = "tt.name LIKE :search_part_{$index}";
                $parameters[":search_part_{$index}"] = "%{$pattern}%";

                continue;
            }

            // Few names have all the letters in that order, so MySQL only has to remove the signs from those.
            $sameWords[] = "tt.name LIKE :search_letters_{$index}"
                . " AND REGEXP_REPLACE(tt.name, :search_ignored, '') LIKE :search_words_{$index}";
            $parameters[":search_letters_{$index}"] = '%' . implode('%', $letters) . '%';
            $parameters[":search_words_{$index}"] = '%' . implode('%', $words) . '%';
        }

        $sameWords = self::any($sameWords);
        $score = 'MATCH(tt.name) AGAINST (:search_any_word)';

        $this->condition = self::any([$sameWords, $score]);
        $this->order = implode(' DESC, ', [self::any($sameName), self::any($sameStart), $sameWords, $score]) . ' DESC';
        $this->parameters = $parameters;
    }

    /**
     * Binds the values that the statement asks for. Only an ordered list needs all of them.
     */
    public function bind(PDOStatement $statement): void
    {
        foreach ($this->parameters as $name => $value) {
            if (str_contains($statement->queryString, $name)) {
                $statement->bindValue($name, $value, PDO::PARAM_STR);
            }
        }
    }

    /**
     * The text as it is written, and with its numbers written the other way.
     *
     * @return list<string>
     */
    private static function getSpellings(string $text): array
    {
        $numbers = self::ROMAN_NUMERALS + array_flip(self::ROMAN_NUMERALS);
        $otherSpelling = preg_replace_callback(
            '/\b' . self::NUMBER . '\b/iu',
            static fn (array $match): string => (string) ($numbers[strtolower($match[0])] ?? $match[0]),
            $text
        );

        return array_values(array_unique([$text, (string) $otherSpelling]));
    }

    /**
     * @return list<string>
     */
    private static function getWords(string $text): array
    {
        return preg_split('/' . self::IGNORED . '/iu', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The words that are enough to find a game by. A number says too little about which game it is.
     *
     * @return array<string>
     */
    private static function getWordsWithoutNumbers(string $text): array
    {
        return preg_grep('/^' . self::NUMBER . '$/i', self::getWords($text), PREG_GREP_INVERT) ?: [];
    }

    /**
     * @param list<string> $conditions
     */
    private static function any(array $conditions): string
    {
        return '(' . implode(' OR ', $conditions) . ')';
    }
}
