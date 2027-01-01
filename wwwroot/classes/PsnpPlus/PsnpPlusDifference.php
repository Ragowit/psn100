<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use PSN100\TrophyMetaStatus;

/**
 * A game whose unobtainable trophies aren't the same here as on PSNP+.
 */
final readonly class PsnpPlusDifference
{
    /**
     * The trophies are numbered from 1, as they are on PSNProfiles.
     *
     * @param array<int, int> $unobtainable ids by number of the trophies that are unobtainable on PSNP+ only
     * @param array<int, int> $obtainable ids by number of the trophies that are unobtainable here only
     * @param list<int> $unknown the numbers on PSNP+ that the game has no trophy for
     */
    public function __construct(
        public int $gameId,
        public string $gameName,
        public ?int $psnprofilesId,
        public array $unobtainable = [],
        public array $obtainable = [],
        public array $unknown = [],
    ) {
    }

    /**
     * @param non-empty-list<array<string, int|string|null>> $rows one for each trophy that isn't the same
     */
    #[\NoDiscard]
    public static function fromRows(array $rows): self
    {
        $unobtainable = [];
        $obtainable = [];
        $unknown = [];

        foreach ($rows as ['number' => $number, 'trophy_id' => $trophyId, 'status' => $status]) {
            if ($trophyId === null) {
                $unknown[] = (int) $number;
            } elseif (TrophyMetaStatus::from((int) $status)->isUnobtainable()) {
                $obtainable[(int) $number] = (int) $trophyId;
            } else {
                $unobtainable[(int) $number] = (int) $trophyId;
            }
        }

        $game = $rows[0];

        return new self(
            (int) $game['game_id'],
            (string) $game['game_name'],
            $game['psnprofiles_id'] === null ? null : (int) $game['psnprofiles_id'],
            $unobtainable,
            $obtainable,
            $unknown
        );
    }
}
