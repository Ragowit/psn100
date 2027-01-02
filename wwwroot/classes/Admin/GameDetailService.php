<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\CommaSeparatedValues;
use PSN100\DatabaseTransaction;
use PSN100\GameAvailabilityStatus;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Merge\MergedGames;
use RuntimeException;

/**
 * Finds the game that the details page shows, and saves what the admin changes there.
 */
final readonly class GameDetailService
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private MergedGames $mergedGames;

    private ChangelogWriter $changelog;

    private IgdbMatchRepository $igdbMatches;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->mergedGames = new MergedGames($database);
        $this->changelog = new ChangelogWriter($database);
        $this->igdbMatches = new IgdbMatchRepository($database);
    }

    public function find(int $gameId): ?GameDetail
    {
        return $this->fetch('tt.id = ?', $gameId);
    }

    public function findByNpCommunicationId(string $npCommunicationId): ?GameDetail
    {
        return $this->fetch('tt.np_communication_id = ?', $npCommunicationId);
    }

    /**
     * @return ChangelogEntryType|null what the changelog says about it, or null when there was nothing to change
     * @throws RuntimeException with what the admin has to correct
     */
    public function save(GameDetail $game): ?ChangelogEntryType
    {
        $this->checkFields($game);
        $this->checkReplacements($game);
        $save = function () use ($game): ?ChangelogEntryType {
            // Merges lock the same row, see MergedGameLock.
            $saved = $this->fetch('tt.id = ? FOR UPDATE OF ttm', $game->id)
                ?? throw new RuntimeException(sprintf('There is no game with id %d.', $game->id));
            self::checkStatus($game, $saved);

            if (!$this->update($game)) {
                return null;
            }

            if ($game->name !== $saved->name || $game->platform !== $saved->platform) {
                $this->igdbMatches->forget($saved->npCommunicationId);
            }

            $change = $game->status === $saved->status
                ? ChangelogEntryType::GAME_UPDATE
                : $game->status->changeType();
            $this->changelog->add($change, $game->id);

            return $change;
        };

        return DatabaseTransaction::runUntilDone($this->database, $save, $this->sleeper);
    }

    private static function checkFields(GameDetail $game): void
    {
        $problem = match (true) {
            $game->name === '' => 'Fill in the name.',
            $game->platform === '' => 'Choose at least one platform.',
            preg_match('/^(?:[A-Z]{2})?$/D', $game->region) !== 1 => 'The region has to be two letters, such as EU.',
            preg_match('/^(?:[1-9]\d*)?$/D', $game->psnprofilesId) !== 1 => 'PSNProfiles ID has to be a number.',
            default => null,
        };

        if ($problem !== null) {
            throw new RuntimeException($problem);
        }
    }

    private function checkReplacements(GameDetail $game): void
    {
        $ids = CommaSeparatedValues::parseTrimmed($game->obsoleteIds);

        if ($ids === []) {
            return;
        }

        if (!array_all($ids, static fn (string $id): bool => preg_match('/^[1-9]\d*$/D', $id) === 1)) {
            throw new RuntimeException('Obsolete Game IDs has to be one or more numbers with commas between.');
        }

        if (in_array((string) $game->id, $ids, true)) {
            throw new RuntimeException('A game can\'t replace itself.');
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $query = $this->database->prepare("SELECT id FROM trophy_title WHERE id IN ({$placeholders})");
        $query->execute($ids);
        $unknownIds = array_diff($ids, $query->fetchAll(PDO::FETCH_COLUMN));

        if ($unknownIds !== []) {
            throw new RuntimeException(sprintf('There is no game with id %s.', implode(' or ', $unknownIds)));
        }
    }

    private static function checkStatus(GameDetail $game, GameDetail $saved): void
    {
        if ($saved->canHave($game->status)) {
            return;
        }

        throw new RuntimeException(
            $saved->mergedGameId === null
                ? 'The game isn\'t a version of any merged game. Merge it on the page for that.'
                : sprintf(
                    'The game is a version of game %d. Take it out on the page for splitting merged games.',
                    $saved->mergedGameId
                )
        );
    }

    /**
     * @return bool whether there was anything to change
     */
    private function update(GameDetail $game): bool
    {
        $query = $this->database->prepare(
            "UPDATE trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            SET
                tt.name = :name,
                tt.icon_url = :icon_url,
                tt.platform = :platform,
                tt.set_version = :set_version,
                ttm.region = NULLIF(:region, ''),
                ttm.psnprofiles_id = NULLIF(:psnprofiles_id, ''),
                ttm.obsolete_ids = NULLIF(:obsolete_ids, ''),
                ttm.message = :message,
                ttm.status = :status
            WHERE tt.id = :id"
        );
        $query->execute([
            'name' => $game->name,
            'icon_url' => $game->iconUrl,
            'platform' => $game->platform,
            'set_version' => $game->setVersion,
            'region' => $game->region,
            'psnprofiles_id' => $game->psnprofilesId,
            'obsolete_ids' => $game->obsoleteIds,
            'message' => $game->message,
            'status' => $game->status->value,
            'id' => $game->id,
        ]);

        return $query->rowCount() > 0;
    }

    /**
     * @param string $condition what comes after WHERE, with a placeholder for the ID
     */
    private function fetch(string $condition, int|string $id): ?GameDetail
    {
        $query = $this->database->prepare(
            "SELECT
                tt.id,
                tt.np_communication_id,
                tt.name,
                tt.icon_url,
                tt.platform,
                tt.set_version,
                ttm.region,
                ttm.psnprofiles_id,
                ttm.obsolete_ids,
                ttm.message,
                ttm.status
            FROM trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE {$condition}"
        );
        $query->execute([$id]);
        /** @var array<string, int|string|null>|false $game */
        $game = $query->fetch(PDO::FETCH_ASSOC);

        if ($game === false) {
            return null;
        }

        $mergedGame = $this->mergedGames->findParent((string) $game['np_communication_id']);

        return new GameDetail(
            (int) $game['id'],
            (string) $game['np_communication_id'],
            $mergedGame === null ? null : $this->mergedGames->findGameId($mergedGame),
            (string) $game['name'],
            (string) $game['icon_url'],
            (string) $game['platform'],
            (string) $game['set_version'],
            (string) $game['region'],
            (string) $game['psnprofiles_id'],
            (string) $game['obsolete_ids'],
            (string) $game['message'],
            GameAvailabilityStatus::from((int) $game['status'])
        );
    }
}
