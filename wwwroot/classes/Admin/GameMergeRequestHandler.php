<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\CommaSeparatedValues;
use PSN100\Merge\GameCloner;
use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\MergeProgress;
use RuntimeException;

/**
 * Does what the forms on the page for merged games ask for.
 */
final readonly class GameMergeRequestHandler
{
    public function __construct(private GameMerger $merger, private GameCloner $cloner)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new GameMerger($database), new GameCloner($database));
    }

    public function handle(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        return match ($request->getPostString('task')) {
            'merge' => $this->mergeGames($request, $stream),
            'connect' => $this->connectTrophies($request),
            'clone' => $this->cloneGame($request, $stream),
            default => throw new RuntimeException('There is nothing to do.'),
        };
    }

    private function mergeGames(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $childId = $request->requirePostId('child', 'Game Child ID');
        $parentId = $request->requirePostId('parent', 'Game Parent ID');
        $method = MergeMethod::tryFrom($request->getPostString('method'))
            ?? throw new RuntimeException('Choose a method.');

        return new AdminTaskResult(
            sprintf('Game %d is merged into game %d.', $childId, $parentId),
            $this->merger->merge($childId, $parentId, $method, new MergeProgress($stream->progress(...)))
        );
    }

    private function connectTrophies(AdminRequest $request): AdminTaskResult
    {
        $parentId = $request->requirePostId('trophyparent', 'Trophy Parent ID');
        $childIds = array_map(
            static fn (string $id): int => ctype_digit($id)
                ? (int) $id
                : throw new RuntimeException('Trophy Child ID has to be one or more numbers with commas between.'),
            CommaSeparatedValues::parseTrimmed($request->getPostString('trophychild'))
        );

        if ($childIds === []) {
            throw new RuntimeException('Fill in Trophy Child ID.');
        }

        $this->merger->connectTrophies($parentId, $childIds);

        return new AdminTaskResult(sprintf('Trophy %s is merged into trophy %d.', implode(', ', $childIds), $parentId));
    }

    private function cloneGame(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $gameId = $request->requirePostId('clone', 'Clone Game ID');
        $cloneId = $this->cloner->clone($gameId);
        $progress = new MergeProgress($stream->progress(...));
        $this->merger->merge($gameId, $cloneId, MergeMethod::Order, $progress);

        return new AdminTaskResult(sprintf(
            'Game %d is cloned, and merged into the new game, which has id %d.',
            $gameId,
            $cloneId
        ));
    }
}
