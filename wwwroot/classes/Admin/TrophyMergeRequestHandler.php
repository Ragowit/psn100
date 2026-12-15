<?php

declare(strict_types=1);

namespace PSN100\Admin;

use CommaSeparatedValues;
use Html;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use TrophyMergeMethod;
use TrophyMergeService;

require_once __DIR__ . '/../CommaSeparatedValues.php';
require_once __DIR__ . '/../Html.php';
require_once __DIR__ . '/../TrophyMergeMethod.php';


class TrophyMergeRequestHandler
{
    public function __construct(private readonly TrophyMergeService $trophyMergeService)
    {
    }

    /**
     * @param array<string, mixed> $postData
     */
    public function handle(array $postData): string
    {
        if ($postData === []) {
            return '';
        }

        try {
            if ($this->isSpecificTrophyMerge($postData)) {
                return $this->handleSpecificTrophyMerge($postData);
            }

            if ($this->isCloneRequest($postData)) {
                return $this->handleCloneRequest($postData);
            }

            if ($this->isGameMerge($postData)) {
                return $this->handleGameMerge($postData);
            }
        } catch (InvalidArgumentException | RuntimeException $exception) {
            return $this->escape($exception->getMessage());
        } catch (Throwable $exception) {
            return 'An unexpected error occurred while processing the request.';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function isSpecificTrophyMerge(array $postData): bool
    {
        if (!array_key_exists('trophyparent', $postData) || !array_key_exists('trophychild', $postData)) {
            return false;
        }

        return $this->isNumeric($postData['trophyparent']);
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function handleSpecificTrophyMerge(array $postData): string
    {
        $parentId = (int) $postData['trophyparent'];
        $childIds = $this->parseChildTrophyIds((string) ($postData['trophychild'] ?? ''));

        return $this->trophyMergeService->mergeSpecificTrophies($parentId, $childIds);
    }

    /**
     * @return int[]
     */
    private function parseChildTrophyIds(string $childTrophies): array
    {
        $childTrophyIds = [];

        foreach (CommaSeparatedValues::parseTrimmed($childTrophies) as $childId) {
            if (!$this->isNumeric($childId)) {
                throw new InvalidArgumentException('Child trophy ids must be numeric.');
            }

            $childTrophyIds[] = (int) $childId;
        }

        return $childTrophyIds;
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function isGameMerge(array $postData): bool
    {
        return $this->isNumericValueFromArray($postData, 'parent')
            && $this->isNumericValueFromArray($postData, 'child');
    }

    /**
     * @param array<string, mixed> $postData
     */
    public function handleGameMergeWithProgress(
        array $postData,
        TrophyMergeProgressListener $progressListener
    ): string {
        if (!$this->isGameMerge($postData)) {
            throw new InvalidArgumentException('Child and parent ids must be numeric.');
        }

        $childId = (int) $postData['child'];
        $parentId = (int) $postData['parent'];
        $method = TrophyMergeMethod::fromMixed($postData['method'] ?? null);

        return $this->trophyMergeService->mergeGames($childId, $parentId, $method, $progressListener);
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function handleGameMerge(array $postData): string
    {
        $childId = (int) $postData['child'];
        $parentId = (int) $postData['parent'];
        $method = TrophyMergeMethod::fromMixed($postData['method'] ?? null);

        return $this->trophyMergeService->mergeGames($childId, $parentId, $method);
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function isCloneRequest(array $postData): bool
    {
        return $this->isNumericValueFromArray($postData, 'clone');
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function handleCloneRequest(array $postData): string
    {
        $cloneId = (int) $postData['clone'];

        return $this->trophyMergeService->cloneGame($cloneId);
    }

    /**
     * @param array<mixed> $values
     */
    private function isNumericValueFromArray(array $values, string $key): bool
    {
        if (!array_key_exists($key, $values)) {
            return false;
        }

        return $this->isNumeric($values[$key]);
    }

    private function isNumeric(null|int|string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return ctype_digit((string) $value);
    }

    private function escape(string $value): string
    {
        return Html::escape($value);
    }
}
