<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Merge\GameCopier;
use PSN100\Merge\MergeProgress;

/**
 * Copies a version of a game to the merged game for the page that asks for it.
 */
final readonly class GameCopyRequestHandler
{
    public function __construct(private GameCopier $copier)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new GameCopier($database));
    }

    public function handle(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $childId = $request->requirePostId('child', 'Game Child ID');
        $parentId = $request->requirePostId('parent', 'Game Parent ID');
        $plan = $this->copier->copy(
            $childId,
            $parentId,
            $request->getPostString('copy_icon_url') === '1',
            $request->getPostString('copy_set_version') === '1',
            new MergeProgress($stream->progress(...))
        );

        return new AdminTaskResult(
            sprintf(
                $plan->isEmpty()
                    ? 'Game %2$d already has everything that game %1$d has.'
                    : 'Game %1$d is copied to game %2$d.',
                $childId,
                $parentId
            ),
            changes: $plan->describe()
        );
    }
}
