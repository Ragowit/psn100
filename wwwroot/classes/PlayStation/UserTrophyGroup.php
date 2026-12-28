<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

final readonly class UserTrophyGroup
{
    public function __construct(
        private PsnTrophyClient $client,
        private string $accountId,
        private string $npCommunicationId,
        private string $npServiceName,
        private string $id,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /**
     * @return list<UserTrophy>
     */
    public function trophies(): array
    {
        return $this->client->userTrophies(
            $this->accountId,
            $this->npCommunicationId,
            $this->npServiceName,
            $this->id,
        );
    }
}
