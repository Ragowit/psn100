<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Merge\MergeProgress;
use PSN100\TrophyMetaStatus;
use RuntimeException;

/**
 * Changes the status of trophies for the page that asks for it.
 */
final readonly class TrophyStatusRequestHandler
{
    public function __construct(private TrophyStatusService $service)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new TrophyStatusService($database));
    }

    public function handle(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $status = TrophyMetaStatus::tryFrom($request->getPostInt('status') ?? -1)
            ?? throw new RuntimeException('Choose a status.');
        $changes = $this->service->save(
            $this->findTrophyIds($request),
            $status,
            new MergeProgress($stream->progress(...))
        );

        return new AdminTaskResult(
            match (count($changes)) {
                0 => sprintf('There was nothing to change: all of them were %s already.', $status->label()),
                1 => sprintf('1 trophy is %s now.', $status->label()),
                default => sprintf('%d trophies are %s now.', count($changes), $status->label()),
            },
            changes: $changes
        );
    }

    /**
     * @return non-empty-list<int>
     */
    private function findTrophyIds(AdminRequest $request): array
    {
        $trophyIds = preg_split('/[\s,]+/', $request->getPostString('trophy'), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        if ($trophyIds === []) {
            return $this->service->findTrophyIds($request->requirePostId('game', 'Game ID or Trophy ID'));
        }

        if ($request->getPostString('game') !== '') {
            throw new RuntimeException('Fill in only one of Game ID and Trophy ID.');
        }

        if (!array_all($trophyIds, static fn (string $trophyId): bool => ctype_digit($trophyId))) {
            throw new RuntimeException('Trophy ID has to be one or more numbers.');
        }

        return array_map(intval(...), $trophyIds);
    }
}
