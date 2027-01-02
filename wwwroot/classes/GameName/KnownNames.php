<?php

declare(strict_types=1);

namespace PSN100\GameName;

use PDO;
use PSN100\GameAvailabilityStatus;

/**
 * The names of the games on the site, as examples of how a new one is written: how a word is spelled, and where a
 * name has a separator. So a name that a person has corrected also helps the next game.
 */
final readonly class KnownNames
{
    /** What belongs to the name of a series when it comes right after it: God Eater 3, X or x, and "& Friends". */
    private const string PART_OF_START = '(?:- |(?:\d+|[IVX]+)(?::| |$)|&|\+|and |vs)';

    /** One on each line. */
    private string $names;

    /**
     * @param list<string> $names
     */
    public function __construct(array $names)
    {
        // A name with nothing but capitals doesn't tell how its words are spelled.
        $this->names = implode("\n", array_filter(
            $names,
            static fn (string $name): bool => preg_match('/\p{Ll}/u', $name) === 1
        ));
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $query = $database->prepare(
            'SELECT tt.name
            FROM trophy_title tt
            JOIN trophy_title_meta ttm USING (np_communication_id)
            WHERE ttm.status <> :merged'
        );
        $query->bindValue(':merged', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        $query->execute();

        return new self(array_values(array_map(strval(...), $query->fetchAll(PDO::FETCH_COLUMN))));
    }

    /**
     * How the names spell the word, such as RPG for rpg. Null when it is new, or when they don't agree.
     */
    #[\NoDiscard]
    public function findSpelling(string $word): ?string
    {
        $pattern = sprintf('/(?<![\p{L}\p{N}])%s(?![\p{L}\p{N}])/iu', preg_quote($word, '/'));
        $total = preg_match_all($pattern, $this->names, $matches);
        $counts = array_count_values($matches[0]);
        arsort($counts);
        $spelling = (string) array_key_first($counts);
        $isCommon = ($counts[$spelling] ?? 0) >= max(2, 0.6 * $total);

        return $isCommon && preg_match('/^\p{Ll}+$/u', $spelling) !== 1 ? $spelling : null;
    }

    /**
     * Whether the names have a separator after this, as in "Hot Wheels: Infinite Rush".
     */
    #[\NoDiscard]
    public function haveSeparatorAfter(string $start): bool
    {
        $start = preg_quote($start, '/');

        return $this->count("/^{$start}(?:: | - )/imu") >= 2
            && $this->count(sprintf('/^%s (?!%s)/imu', $start, self::PART_OF_START)) === 0;
    }

    /**
     * Whether the names have a separator before this, as in "The Witcher 3: Complete Edition".
     */
    #[\NoDiscard]
    public function haveSeparatorBefore(string $end): bool
    {
        $end = preg_quote($end, '/');
        $separated = $this->count("/(?:: | - ){$end}$/imu");

        return $separated >= 3 && $this->count("/[^:\-] {$end}$/imu") <= 0.2 * $separated;
    }

    private function count(string $pattern): int
    {
        return (int) preg_match_all($pattern, $this->names);
    }
}
