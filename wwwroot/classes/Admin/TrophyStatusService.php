<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use PDO;
use PSN100\TrophyCalculator;
use PSN100\TrophyMetaStatus;
use RuntimeException;
use Throwable;

final readonly class TrophyStatusService
{
    private TrophyCalculator $trophyCalculator;

    public function __construct(
        private PDO $database,
        ?TrophyCalculator $trophyCalculator = null,
    ) {
        $this->trophyCalculator = $trophyCalculator ?? new TrophyCalculator($database);
    }

    /**
     * @param int[] $trophyIds
     */
    public function updateTrophies(array $trophyIds, int|TrophyMetaStatus $status): TrophyStatusUpdateResult
    {
        $metaStatus = TrophyMetaStatus::fromMixed($status);
        $trophyIds = $trophyIds
            |> (fn(array $ids): array => array_map(intval(...), $ids))
            |> array_unique(...)
            |> array_values(...);

        if ($trophyIds === []) {
            throw new InvalidArgumentException('No trophies were provided.');
        }

        $this->database->beginTransaction();
        try {
            $trophyNames = [];
            $trophyIdsByTitle = [];

            foreach ($trophyIds as $trophyId) {
                $trophy = $this->updateTrophyStatus($trophyId, $metaStatus);
                $trophyNames[] = $trophyId . ' (' . $trophy['name'] . ')';
                $trophyIdsByTitle[$trophy['np_communication_id']][] = $trophyId;
            }

            foreach ($trophyIdsByTitle as $npCommunicationId => $titleTrophyIds) {
                $this->trophyCalculator->recalculateChangedTrophies($npCommunicationId, $titleTrophyIds);
                $this->recordChange($npCommunicationId, $metaStatus);
            }

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }

        return new TrophyStatusUpdateResult($trophyNames, $metaStatus->label());
    }

    /**
     * @return array{np_communication_id: string, name: string}
     */
    private function updateTrophyStatus(int $trophyId, TrophyMetaStatus $status): array
    {
        $query = $this->database->prepare('UPDATE trophy_meta SET status = :status WHERE trophy_id = :trophy_id');
        $query->bindValue(':status', $status->value, PDO::PARAM_INT);
        $query->bindValue(':trophy_id', $trophyId, PDO::PARAM_INT);
        $query->execute();

        $query = $this->database->prepare('SELECT np_communication_id, name FROM trophy WHERE id = :trophy_id');
        $query->bindValue(':trophy_id', $trophyId, PDO::PARAM_INT);
        $query->execute();

        /** @var array{np_communication_id: string, name: string}|false $trophy */
        $trophy = $query->fetch(PDO::FETCH_ASSOC);

        if ($trophy === false) {
            throw new RuntimeException('Trophy not found: ' . $trophyId);
        }

        return $trophy;
    }

    private function recordChange(string $npCommunicationId, TrophyMetaStatus $status): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psn100_change (change_type, param_1)
            SELECT :change_type, id
            FROM trophy_title
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':change_type', $status->changeType()->value, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }
}
