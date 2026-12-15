<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class GameDetailPageResult
{
    public function __construct(
        private ?GameDetail $gameDetail,
        private ?string $successMessage,
        private ?string $errorMessage,
    ) {
    }

    public function getGameDetail(): ?GameDetail
    {
        return $this->gameDetail;
    }

    public function getSuccessMessage(): ?string
    {
        return $this->successMessage;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }
}
