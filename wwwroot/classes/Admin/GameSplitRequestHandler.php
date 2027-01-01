<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Merge\GameSplitter;
use PSN100\Merge\MergeProgress;
use PSN100\Merge\SplitOutcome;
use RuntimeException;

/**
 * Does what the forms on the page for splitting merged games ask for.
 */
final readonly class GameSplitRequestHandler
{
    public function __construct(private GameSplitter $splitter)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new GameSplitter($database));
    }

    public function handle(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $progress = new MergeProgress($stream->progress(...));

        return match ($request->getPostString('task')) {
            'split' => $this->splitGame($request, $progress),
            'reset' => $this->resetGame($request, $progress),
            'delete' => $this->deleteGame($request, $progress),
            default => throw new RuntimeException('There is nothing to do.'),
        };
    }

    private function splitGame(AdminRequest $request, MergeProgress $progress): AdminTaskResult
    {
        $versionId = $request->requirePostId('version', 'Version ID');
        $outcome = SplitOutcome::tryFrom($request->getPostString('obsolete'))
            ?? throw new RuntimeException('Choose what is obsolete afterwards.');
        $split = $this->splitter->split($versionId, $outcome, $progress);
        $message = sprintf('Game %d is taken out of game %d', $versionId, $split->mergedGameId)
            . ($split->lastVersionId === null
                ? '.'
                : sprintf(', which is deleted because game %d was its only other version.', $split->lastVersionId))
            . match ($outcome) {
                SplitOutcome::VersionIsObsolete => self::describeReplacement($versionId, $split->othersId()),
                SplitOutcome::OthersAreObsolete => self::describeReplacement($split->othersId(), $versionId),
                SplitOutcome::BothCount => '',
            };
        $notes = $split->deletedTrophies === []
            ? []
            : [sprintf(
                'Game %d no longer has the trophies that only game %d had: %s.',
                $split->mergedGameId,
                $versionId,
                implode(', ', $split->deletedTrophies)
            )];

        return new AdminTaskResult($message, $notes);
    }

    private static function describeReplacement(int $obsoleteId, int $replacementId): string
    {
        return sprintf(' Game %d is obsolete, and game %d replaces it.', $obsoleteId, $replacementId);
    }

    private function resetGame(AdminRequest $request, MergeProgress $progress): AdminTaskResult
    {
        $gameId = $request->requirePostId('game', 'Game ID');
        $this->splitter->reset($gameId, $progress);

        return new AdminTaskResult(sprintf('Game %d is reset. Its versions are games of their own.', $gameId));
    }

    private function deleteGame(AdminRequest $request, MergeProgress $progress): AdminTaskResult
    {
        $gameId = $request->requirePostId('game', 'Game ID');
        $withoutReplacement = $this->splitter->delete($gameId, $progress);

        return new AdminTaskResult(
            sprintf('Game %d is deleted. Its versions are games of their own.', $gameId),
            array_map(
                static fn (int $obsoleteId): string => sprintf(
                    'Game %d is obsolete, but has no replacement now.',
                    $obsoleteId
                ),
                $withoutReplacement
            )
        );
    }
}
