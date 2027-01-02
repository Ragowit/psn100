<?php

declare(strict_types=1);

namespace PSN100\GameName;

use PDO;
use PSN100\Psn100Logger;

/**
 * Gives a game the name that it has on IGDB, as long as it has the one that the site wrote from Sony's. A name that a
 * person has corrected stays.
 */
final readonly class GameRenamer
{
    private Psn100Logger $logger;

    public function __construct(private PDO $database)
    {
        $this->logger = new Psn100Logger($database);
    }

    /**
     * Call it in the transaction that links the game.
     */
    public function renameAfterIgdb(string $npCommunicationId, string $igdbName): void
    {
        $query = $this->database->prepare(
            "SELECT tt.name, tg.name AS sony_name
            FROM trophy_title tt
            JOIN trophy_group tg USING (np_communication_id)
            WHERE tt.np_communication_id = ? AND tg.group_id = 'default'
            FOR UPDATE OF tt"
        );
        $query->execute([$npCommunicationId]);
        /** @var array{name: string, sony_name: string}|false $game */
        $game = $query->fetch(PDO::FETCH_ASSOC);

        if ($game === false) {
            return;
        }

        $formatter = GameNameFormatter::fromDatabase($this->database);
        $name = $formatter->adoptIgdbName($game['name'], $igdbName);

        if ($name === $game['name'] || $game['name'] !== $formatter->format($game['sony_name'])) {
            return;
        }

        $this->database->prepare('UPDATE trophy_title SET name = ? WHERE np_communication_id = ?')
            ->execute([$name, $npCommunicationId]);
        $this->logger->log(sprintf(
            'IGDB automatic match renamed "%s" (%s) to "%s".',
            $game['name'],
            $npCommunicationId,
            $name
        ));
    }
}
