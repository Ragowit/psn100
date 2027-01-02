<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PDO;
use PDOException;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;
use PSN100\Image\ImageDirectory;
use PSN100\Image\ImageDownloader;
use PSN100\Image\PsnImageResolver;
use PSN100\PlayStation\PsnTitle;
use PSN100\PlayStation\PsnTrophy;
use PSN100\PlayStation\PsnTrophyGroup;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;

/**
 * Brings the catalog up to date with a title from Sony: trophy_title, trophy_group and trophy, with the rows for
 * their owners and rarity.
 *
 * The pictures are downloaded first, because that can take minutes. Everything is then saved in one transaction
 * together with the history, the changelog and the log, so an interruption can't leave out any of them.
 */
final readonly class CatalogUpdater
{
    /** MySQL's error code for a row that is there already. */
    private const int DUPLICATE_KEY = 1062;

    private CatalogWriter $writer;

    private ChangelogWriter $changelog;

    private Psn100Logger $logger;

    private TrophyCalculator $trophyCalculator;

    private TrophyHistoryRecorder $historyRecorder;

    public function __construct(private PDO $database, private CatalogUpdatePlanner $planner)
    {
        $this->writer = new CatalogWriter($database);
        $this->changelog = new ChangelogWriter($database);
        $this->logger = new Psn100Logger($database);
        $this->trophyCalculator = new TrophyCalculator($database);
        $this->historyRecorder = new TrophyHistoryRecorder($database);
    }

    /**
     * @param \Closure(string): void $logPictureProblem
     */
    #[\NoDiscard]
    public static function fromDatabase(
        PDO $database,
        \Closure $logPictureProblem,
        ImageDownloader $imageDownloader = new ImageDownloader(),
        ImageDirectory $images = new ImageDirectory(),
    ): self {
        $pictures = new TitlePictures(
            $imageDownloader,
            PsnImageResolver::fromDatabase($database, $images),
            $logPictureProblem
        );

        return new self($database, new CatalogUpdatePlanner($database, $pictures));
    }

    /**
     * After a scan has come across the title.
     *
     * @return CatalogUpdate What was saved.
     */
    public function update(PsnTitle $title): CatalogUpdate
    {
        return $this->save($title, false, static function (): void {
        });
    }

    /**
     * On a person's order. Fetches every picture again.
     *
     * @param \Closure(int, int, string): void $onProgress see CatalogUpdatePlanner::plan()
     * @return CatalogUpdate What was saved.
     */
    public function refresh(PsnTitle $title, \Closure $onProgress): CatalogUpdate
    {
        return $this->save($title, true, $onProgress);
    }

    /**
     * @param \Closure(int, int, string): void $onProgress
     */
    private function save(PsnTitle $title, bool $isRescan, \Closure $onProgress): CatalogUpdate
    {
        while (true) {
            $stored = StoredTitle::load($this->database, $title->npCommunicationId);
            $update = $this->planner->plan($title, $stored, $isRescan, $onProgress);

            if ($this->saveIfUnchanged($title, $update)) {
                return $update;
            }

            // Another worker or a person was faster. Compare with what they have saved, which often is the same.
        }
    }

    /**
     * @return bool False when the catalog no longer has what the update was compared with, so nothing was saved.
     */
    private function saveIfUnchanged(PsnTitle $title, CatalogUpdate $update): bool
    {
        return DatabaseTransaction::run($this->database, function () use ($title, $update): bool {
            $titleId = $this->saveTitle($update);

            if ($titleId === null) {
                return false;
            }

            $this->writer->saveGroups($update);
            $this->writer->saveTrophies($update);
            $trophyIds = $update->findTrophyIdsOfAnotherType();

            if ($trophyIds !== []) {
                $this->trophyCalculator->recalculateChangedTrophies($title->npCommunicationId, $trophyIds);
            }

            $this->record($titleId, $title, $update);
            $this->rememberVerification($title, $update);

            return true;
        });
    }

    /**
     * Also makes other workers that want to save the same title wait until this transaction is done.
     *
     * @return int|null The title's id, or null when somebody else has changed the title. Nothing is saved then.
     */
    private function saveTitle(CatalogUpdate $update): ?int
    {
        $stored = $update->stored;

        if ($stored->title === null) {
            try {
                $titleId = $this->writer->insertTitle($update);
            } catch (PDOException $exception) {
                return ($exception->errorInfo[1] ?? null) === self::DUPLICATE_KEY ? null : throw $exception;
            }
        } else {
            $titleId = (int) $stored->title['id'];
            $query = $this->database->prepare('SELECT id FROM trophy_title WHERE id = :id FOR UPDATE');
            $query->bindValue(':id', $titleId, PDO::PARAM_INT);
            $query->execute();

            if (!StoredTitle::load($this->database, $stored->npCommunicationId)->equals($stored)) {
                return null;
            }

            $this->writer->updateTitle($update);
        }

        if (!isset($stored->title['status'])) {
            $this->writer->insertTitleMeta($stored->npCommunicationId);
        }

        return $titleId;
    }

    /**
     * Leaves the traces of the update: lines in the log for the groups that a person has to look at, a snapshot in
     * the history of the title, and an entry in the changelog.
     */
    private function record(int $titleId, PsnTitle $title, CatalogUpdate $update): void
    {
        $groupsWithNewTrophies = array_filter(
            $title->groups,
            static fn (PsnTrophyGroup $group): bool => array_any(
                $group->trophies,
                static fn (PsnTrophy $trophy): bool => $update->isNewTrophy($trophy->id)
            )
        );

        foreach ($groupsWithNewTrophies as $group) {
            // The page with the log makes links of the ids, see LogMessageRenderer.
            $this->logger->log(sprintf(
                '%s for %s. %s, %s, %s',
                $update->stored->isMerged() ? 'New trophies added' : 'SET VERSION',
                $title->name,
                $title->npCommunicationId,
                $group->id,
                $group->name
            ));
        }

        if ($update->changesHistory()) {
            $this->logger->log(sprintf(
                'Recorded new trophy_title_history entry %d for trophy_title.id %d',
                $this->historyRecorder->recordByTitleId($titleId),
                $titleId
            ));
        }

        if ($groupsWithNewTrophies !== []) {
            $this->changelog->add(ChangelogEntryType::GAME_VERSION, $titleId);
        }
    }

    /**
     * The scans leave the title alone for a while after this, see StoredTitle::isRecentlyVerified(). They have to come
     * back at once when something is missing, also when nothing was missing a moment ago.
     */
    private function rememberVerification(PsnTitle $title, CatalogUpdate $update): void
    {
        if (version_compare($title->setVersion, (string) ($update->stored->title['set_version'] ?? ''), '<')) {
            // An old answer tells nothing about the version that is here.
            return;
        }

        $query = $this->database->prepare(
            'UPDATE trophy_title
            SET verified_at = IF(:is_complete, NOW(), NULL)
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':is_complete', (int) ($title->isComplete && $update->hasAllPictures), PDO::PARAM_INT);
        $query->bindValue(':np_communication_id', $title->npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }
}
