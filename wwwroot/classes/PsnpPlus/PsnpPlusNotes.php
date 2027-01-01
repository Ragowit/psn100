<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use PDO;
use PSN100\Game\Game;
use PSN100\Game\GameDetails;

/**
 * Finds the notes of PSNP+ for the pages of a game.
 */
final readonly class PsnpPlusNotes
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @param list<Game> $versions the games that are merged into the game
     * @return list<PsnpPlusNote> the game's own, and the different ones of its versions in their order
     */
    #[\NoDiscard]
    public function find(GameDetails $game, array $versions): array
    {
        $texts = $this->fetchTexts($game);
        // A version without a note of its own has that of the merged game.
        $ownText = $texts[$game->id] ?? ($versions === [] ? array_first($texts) : null);
        $notes = $ownText === null ? [] : [new PsnpPlusNote($ownText)];
        $versionsByText = [];

        foreach ($versions as $version) {
            $text = $texts[$version->id] ?? null;

            if ($text !== null && $text !== $ownText) {
                $versionsByText[$text][] = $version;
            }
        }

        foreach ($versionsByText as $text => $versionsWithText) {
            $notes[] = new PsnpPlusNote(
                (string) $text,
                count($versionsWithText) === count($versions) ? [] : $versionsWithText
            );
        }

        return $notes;
    }

    /**
     * @return array<int, string> by the id of the game, of its versions or of the merged game it belongs to
     */
    private function fetchTexts(GameDetails $game): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                tt.id,
                listed.note
            FROM
                trophy_title_meta ttm
                JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id
                JOIN psnp_plus_game listed ON listed.psnprofiles_id = ttm.psnprofiles_id
            WHERE
                (
                    ttm.np_communication_id IN (:np_communication_id, :merged_np_communication_id)
                    OR ttm.parent_np_communication_id = :np_communication_id
                )
                AND listed.note IS NOT NULL
            SQL
        );
        $query->execute([
            'np_communication_id' => $game->npCommunicationId,
            'merged_np_communication_id' => $game->parentNpCommunicationId,
        ]);
        /** @var array<int, string> $texts */
        $texts = $query->fetchAll(PDO::FETCH_KEY_PAIR);

        return $texts;
    }
}
