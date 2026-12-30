<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The scales that tell how rare a trophy is. Both count the top 10,000 players who have earned it.
 */
enum RarityScale: string implements ListSort
{
    /** Out of all of them. */
    case Rarity = 'rarity';

    /** Out of those who have the game. */
    case Difficulty = 'difficulty';

    #[\Override]
    public function getLabel(): string
    {
        return $this->name;
    }

    /**
     * Each name with the highest percentage it goes for, from the rarest.
     *
     * @return non-empty-list<array{TrophyRarityName, float}>
     */
    public function getLimits(): array
    {
        return match ($this) {
            self::Rarity => [
                [TrophyRarityName::Legendary, 0.02],
                [TrophyRarityName::Epic, 0.2],
                [TrophyRarityName::Rare, 2.0],
                [TrophyRarityName::Uncommon, 10.0],
                [TrophyRarityName::Common, 100.0],
            ],
            self::Difficulty => [
                [TrophyRarityName::Legendary, 1.0],
                [TrophyRarityName::Epic, 5.0],
                [TrophyRarityName::Rare, 20.0],
                [TrophyRarityName::Uncommon, 60.0],
                [TrophyRarityName::Common, 100.0],
            ],
        };
    }

    #[\NoDiscard]
    public function getName(float $percent): TrophyRarityName
    {
        foreach ($this->getLimits() as [$name, $highestPercent]) {
            if ($percent <= $highestPercent) {
                return $name;
            }
        }

        return TrophyRarityName::Common;
    }

    /**
     * What getName() does, as SQL. The percentage is rounded like the one that trophy_meta stores and the pages show.
     */
    #[\NoDiscard]
    public function toSqlCase(string $percentExpression): string
    {
        $sql = 'CASE';

        foreach (array_slice($this->getLimits(), 0, -1) as [$name, $highestPercent]) {
            $sql .= " WHEN ROUND({$percentExpression}, 2) <= {$highestPercent} THEN {$name->toSqlLiteral()}";
        }

        return $sql . ' ELSE ' . TrophyRarityName::Common->toSqlLiteral() . ' END';
    }
}
