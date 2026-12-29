<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\RequestParameter;

final readonly class LogDeletionRequest
{
    /**
     * @param list<int> $bulkDeletionIds
     */
    private function __construct(
        private ?LogDeletionAction $action,
        private ?int $singleDeletionId,
        /** @var list<int> */
        private array $bulkDeletionIds,
        private ?string $errorMessage
    ) {
    }

    /**
     * @param array<string, mixed> $postData
     */
    #[\NoDiscard]
    public static function fromPostData(array $postData): self
    {
        $action = null;
        $singleDeletionId = null;
        $bulkDeletionIds = [];
        $errorMessage = null;

        if (array_key_exists('delete_id', $postData)) {
            $action = LogDeletionAction::Single;
            $singleDeletionId = RequestParameter::toPositiveInt($postData['delete_id'] ?? null);

            if ($singleDeletionId === null) {
                $errorMessage = 'Please provide a valid log entry ID to delete.';
            }
        } elseif (array_key_exists('delete_selected', $postData) || array_key_exists('delete_ids', $postData)) {
            $action = LogDeletionAction::Bulk;
            $bulkDeletionIds = self::parsePositiveIntList($postData['delete_ids'] ?? []);

            if ($bulkDeletionIds === []) {
                $errorMessage = 'Please select at least one log entry to delete.';
            }
        }

        return new self($action, $singleDeletionId, $bulkDeletionIds, $errorMessage);
    }

    public function hasError(): bool
    {
        return $this->errorMessage !== null;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function isSingleDeletion(): bool
    {
        return $this->action === LogDeletionAction::Single && !$this->hasError();
    }

    public function isBulkDeletion(): bool
    {
        return $this->action === LogDeletionAction::Bulk && !$this->hasError();
    }

    public function getSingleDeletionId(): ?int
    {
        return $this->singleDeletionId;
    }

    /**
     * @return list<int>
     */
    public function getBulkDeletionIds(): array
    {
        return $this->bulkDeletionIds;
    }

    /**
     * @param mixed $values
     * @return list<int>
     */
    private static function parsePositiveIntList(mixed $values): array
    {
        if (!is_iterable($values)) {
            return [];
        }

        $uniqueValues = [];

        foreach ($values as $value) {
            $parsed = RequestParameter::toPositiveInt($value);

            if ($parsed === null) {
                continue;
            }

            $uniqueValues[$parsed] = $parsed;
        }

        if ($uniqueValues !== []) {
            ksort($uniqueValues);
        }

        return array_values($uniqueValues);
    }
}
