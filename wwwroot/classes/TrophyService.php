<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Finds who has earned a trophy, among the 10,000 highest ranked players.
 */
final readonly class TrophyService
{
    private const int LIST_LENGTH = 50;

    public function __construct(private PDO $database)
    {
    }

    /**
     * The first and the latest players to earn a trophy. Those without a date come last in both lists.
     *
     * One read gives both lists. Most of the ranked players have a popular trophy, and it is to find them that takes
     * time.
     *
     * @return array{first: list<TrophyAchiever>, latest: list<TrophyAchiever>}
     */
    #[\NoDiscard]
    public function getAchievers(Trophy $trophy): array
    {
        $columns = ListedPlayer::COLUMNS;
        $length = self::LIST_LENGTH;
        // MySQL expects the ranked players to take longer to look up than they do, and would often read
        // everyone who has a common trophy instead.
        $isCommon = RarityScale::Rarity->getName($trophy->rarityPercent) === TrophyRarityName::Common;
        $hint = $isCommon ? '/*+ JOIN_ORDER(r, te) */' : '';
        $query = $this->database->prepare(<<<SQL
            SELECT {$columns}, achiever.earned_date, achiever.first_place, achiever.latest_place
            FROM (
                SELECT {$hint}
                    te.account_id,
                    te.earned_date,
                    ROW_NUMBER() OVER (ORDER BY te.earned_date IS NULL, te.earned_date, te.account_id) AS first_place,
                    ROW_NUMBER() OVER (ORDER BY te.earned_date DESC, te.account_id DESC) AS latest_place
                FROM player_ranking r
                JOIN trophy_earned te
                    ON te.trophy_id = :trophy_id AND te.account_id = r.account_id AND te.earned = 1
                WHERE r.ranking <= 10000
            ) achiever
            JOIN player p ON p.account_id = achiever.account_id
            WHERE achiever.first_place <= {$length} OR achiever.latest_place <= {$length}
            SQL);
        $query->bindValue(':trophy_id', $trophy->id, PDO::PARAM_INT);
        $query->execute();
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return [
            'first' => self::toList($rows, 'first_place'),
            'latest' => self::toList($rows, 'latest_place'),
        ];
    }

    /**
     * @param array<array<string, mixed>> $rows
     * @return list<TrophyAchiever>
     */
    private static function toList(array $rows, string $placeColumn): array
    {
        usort($rows, static fn (array $a, array $b): int => $a[$placeColumn] <=> $b[$placeColumn]);

        return array_map(TrophyAchiever::fromRow(...), array_slice($rows, 0, self::LIST_LENGTH));
    }
}
