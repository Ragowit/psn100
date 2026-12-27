<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * SQL for a trophy list's first release date. A merged list (Assassin's Creed II, PS3 + PS4) gets
 * the earliest date among the IGDB game it is linked to and the IGDB games its merge children are
 * linked to, so it sorts by when the game first came out even when it is linked to the remaster.
 * A list without a dated link of its own has no date.
 */
final readonly class IgdbMergedReleaseDate
{
    /**
     * @param string $npCommunicationIdColumn a trusted column reference such as "tt.np_communication_id"
     */
    #[\NoDiscard]
    public static function sql(string $npCommunicationIdColumn): string
    {
        if (preg_match('/^[a-z_]+\.[a-z_]+$/', $npCommunicationIdColumn) !== 1) {
            throw new \InvalidArgumentException('Expected a qualified column name.');
        }

        // One correlated subquery driven by the list's own link, so lists without a link cost one
        // primary-key lookup and the merge children are only read for linked lists. CASE instead of
        // LEAST so the same SQL runs on SQLite in the tests; with no dated child, MIN() is NULL, the
        // comparison is NULL and the list keeps its own date.
        return sprintf(
            '(SELECT CASE WHEN MIN(child_game.first_release_date) < own_game.first_release_date'
                . ' THEN MIN(child_game.first_release_date) ELSE own_game.first_release_date END'
                . ' FROM igdb_link own_link'
                . ' JOIN igdb_game own_game ON own_game.id = own_link.igdb_game_id'
                . ' LEFT JOIN trophy_title_meta child_meta'
                . ' ON child_meta.parent_np_communication_id = own_link.np_communication_id'
                . ' LEFT JOIN igdb_link child_link ON child_link.np_communication_id = child_meta.np_communication_id'
                . ' LEFT JOIN igdb_game child_game ON child_game.id = child_link.igdb_game_id'
                . ' WHERE own_link.np_communication_id = %s'
                . ' GROUP BY own_game.first_release_date)',
            $npCommunicationIdColumn
        );
    }
}
