<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\CatalogWriter;
use PSN100\Catalog\StoredTitle;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;

/**
 * Makes a merged game look like one of its versions, with the trophies that are new there.
 */
final readonly class GameCopier
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private MergedGames $mergedGames;

    private GameCopyPlanner $planner;

    private CatalogWriter $writer;

    private TrophyCalculator $calculator;

    private TrophyHistoryRecorder $historyRecorder;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->mergedGames = new MergedGames($database);
        $this->planner = new GameCopyPlanner();
        $this->writer = new CatalogWriter($database);
        $this->calculator = new TrophyCalculator($database);
        $this->historyRecorder = new TrophyHistoryRecorder($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * Also merges the child into the parent if that isn't done already, because every trophy in the child has one in
     * the parent afterwards.
     *
     * @return GameCopyPlan what was changed in the parent
     * @throws MergeException when the games don't belong together
     */
    public function copy(
        int $childId,
        int $parentId,
        bool $copiesIcon = true,
        bool $copiesSetVersion = true,
        MergeProgress $progress = new MergeProgress(),
    ): GameCopyPlan {
        $childNpCommunicationId = $this->mergedGames->findNpCommunicationId($childId);
        $parentNpCommunicationId = $this->mergedGames->findNpCommunicationId($parentId);
        $copy = function () use (
            $childId,
            $childNpCommunicationId,
            $parentId,
            $parentNpCommunicationId,
            $copiesIcon,
            $copiesSetVersion,
            $progress
        ): GameCopyPlan {
            $progress->report(5, 'Comparing the games…');
            $this->mergedGames->claim($parentNpCommunicationId, $childNpCommunicationId);
            $child = StoredTitle::load($this->database, $childNpCommunicationId);
            $connections = $this->mergedGames->fetchConnections($childNpCommunicationId);
            $plan = $this->planner->plan(
                $child,
                StoredTitle::load($this->database, $parentNpCommunicationId),
                $connections,
                $copiesIcon,
                $copiesSetVersion
            );

            if ($child->isMerged() && $plan->isEmpty() && $plan->connections === $connections) {
                return $plan;
            }

            $progress->report(10, 'Copying the groups and trophies…');
            $this->savePlan($plan);
            $this->mergedGames->connect($child, $parentNpCommunicationId, $plan->connections, $progress);
            $this->calculator->recalculateChangedTrophies($parentNpCommunicationId, $plan->findRevaluedTrophyIds());

            if (!$child->isMerged()) {
                $this->changelog->add(ChangelogEntryType::GAME_MERGE, $childId, $parentId);
            }

            $this->changelog->add(ChangelogEntryType::GAME_COPY, $childId, $parentId);

            if ($plan->update->changesHistory()) {
                $this->historyRecorder->recordByTitleId($parentId);
            }

            return $plan;
        };

        return DatabaseTransaction::runUntilDone($this->database, $copy, $this->sleeper);
    }

    private function savePlan(GameCopyPlan $plan): void
    {
        $this->writer->updateTitle($plan->update);
        $this->writer->saveGroups($plan->update);
        $this->writer->saveTrophies($plan->update);

        $query = $this->database->prepare(
            'UPDATE trophy t
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            SET tm.status = :status
            WHERE t.np_communication_id = :np_communication_id AND t.order_id = :order_id'
        );
        $query->bindValue(':np_communication_id', $plan->update->stored->npCommunicationId, PDO::PARAM_STR);

        foreach ($plan->statuses as $orderId => $status) {
            $query->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $query->bindValue(':status', $status, PDO::PARAM_INT);
            $query->execute();
        }
    }
}
