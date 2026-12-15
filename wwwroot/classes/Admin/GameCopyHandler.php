<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Html;
use InvalidArgumentException;
use RequestParameter;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/../Html.php';
require_once __DIR__ . '/../RequestParameter.php';

final readonly class GameCopyHandler
{
    public function __construct(private GameCopyService $gameCopyService)
    {
    }

    /**
     * @param array<string, mixed> $postData
     */
    public function handle(array $postData): string
    {
        if (!$this->hasRequiredIds($postData)) {
            return '';
        }

        $childId = $this->filterId($postData['child'] ?? null);
        $parentId = $this->filterId($postData['parent'] ?? null);

        if ($childId === null || $parentId === null) {
            return 'Child and parent must be numeric IDs.';
        }

        $copyIconUrl = $this->shouldCopySetting($postData, 'copy_icon_url');
        $copySetVersion = $this->shouldCopySetting($postData, 'copy_set_version');

        try {
            $this->gameCopyService->copyChildToParent(
                $childId,
                $parentId,
                $copyIconUrl,
                $copySetVersion
            );
        } catch (InvalidArgumentException | RuntimeException $exception) {
            return $this->escape($exception->getMessage());
        } catch (Throwable $exception) {
            return 'An unexpected error occurred while copying game data.';
        }

        return 'The group and trophy data have been copied.';
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function hasRequiredIds(array $postData): bool
    {
        return array_key_exists('child', $postData) && array_key_exists('parent', $postData);
    }

    private function filterId(null|int|string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if (!ctype_digit((string) $value)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @param array<string, mixed> $postData
     */
    private function shouldCopySetting(array $postData, string $key): bool
    {
        if (!array_key_exists($key, $postData)) {
            return true;
        }

        $value = $postData[$key];

        if (is_array($value)) {
            $value = RequestParameter::lastScalar($value);
        }

        $value = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $value ?? true;
    }

    private function escape(string $value): string
    {
        return Html::escape($value);
    }
}
