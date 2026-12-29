<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\RequestParameter;

final readonly class PlayerReportDeletionRequest
{
    private function __construct(
        private ?int $deleteId,
        private ?string $errorMessage,
    ) {
    }

    /**
     * @param array<string, mixed> $postData
     */
    #[\NoDiscard]
    public static function fromPostData(array $postData): self
    {
        if (!array_key_exists('delete_id', $postData)) {
            return new self(null, null);
        }

        $deleteId = RequestParameter::toPositiveInt($postData['delete_id'] ?? null);

        if ($deleteId === null) {
            return new self(null, 'Please provide a valid report ID to delete.');
        }

        return new self($deleteId, null);
    }

    public function hasError(): bool
    {
        return $this->errorMessage !== null;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    #[\NoDiscard('Check whether the deletion request is valid before deleting a report.')]
    public function isValidDeletion(): bool
    {
        return $this->deleteId !== null && !$this->hasError();
    }

    public function getDeleteId(): ?int
    {
        return $this->deleteId;
    }
}
