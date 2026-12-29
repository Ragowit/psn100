<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerLogPage
{
    /**
     * @var list<PlayerTrophy>
     */
    private array $trophies;

    private int $totalTrophies;

    public function __construct(
        PlayerLogService $service,
        PlayerLogFilter $filter,
        int $accountId,
        PlayerStatus $playerStatus,
    ) {
        $trophies = [];
        $totalTrophies = 0;

        if ($this->shouldLoadPlayerLog($playerStatus)) {
            $totalTrophies = $service->countTrophies($accountId, $filter);

            if ($totalTrophies > 0) {
                $trophies = $service->getTrophies(
                    $accountId,
                    $filter,
                    0,
                    PlayerLogService::PAGE_SIZE
                );
            }
        }

        $this->trophies = $trophies;
        $this->totalTrophies = $totalTrophies;
    }

    /**
     * @return list<PlayerTrophy>
     */
    public function getTrophies(): array
    {
        return $this->trophies;
    }

    public function getTotalTrophies(): int
    {
        return $this->totalTrophies;
    }

    private function shouldLoadPlayerLog(PlayerStatus $playerStatus): bool
    {
        return !$playerStatus->isRestricted();
    }
}
