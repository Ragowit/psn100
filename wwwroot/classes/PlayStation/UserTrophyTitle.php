<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * An entry in a player's trophy list. PsnTitle has everything about the title itself.
 */
final readonly class UserTrophyTitle
{
    public function __construct(
        private PsnClient $client,
        private string $accountId,
        private string $npCommunicationId,
        private string $npServiceName,
        private string $name,
        private string $iconUrl,
        private string $setVersion,
        private string $lastUpdatedDateTime,
        private ?PsnHttpResponse $response = null,
    ) {
    }

    /**
     * Only the ids are required. The scanner has its own handling for a missing icon or date,
     * and one incomplete entry must not make the whole list unreadable.
     */
    #[\NoDiscard]
    public static function fromPayload(
        PsnClient $client,
        string $accountId,
        PsnPayload $title,
        ?PsnHttpResponse $response = null,
    ): self {
        return new self(
            $client,
            $accountId,
            $title->requiredString('npCommunicationId'),
            $title->requiredString('npServiceName'),
            $title->string('trophyTitleName'),
            $title->string('trophyTitleIconUrl'),
            $title->string('trophySetVersion'),
            $title->string('lastUpdatedDateTime'),
            $response,
        );
    }

    public function npCommunicationId(): string
    {
        return $this->npCommunicationId;
    }

    /**
     * Which of Sony's services has the title, see NpServiceName.
     */
    public function npServiceName(): string
    {
        return $this->npServiceName;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function iconUrl(): string
    {
        return $this->iconUrl;
    }

    public function trophySetVersion(): string
    {
        return $this->setVersion;
    }

    public function lastUpdatedDateTime(): string
    {
        return $this->lastUpdatedDateTime;
    }

    /**
     * @return list<UserTrophy> The player's progress on every trophy, in all groups.
     */
    public function trophies(): array
    {
        return $this->client->userTrophies($this->accountId, $this->npCommunicationId, $this->npServiceName);
    }

    /**
     * The headers of the response that held this entry, for the log.
     */
    public function describeResponse(): string
    {
        return $this->response?->describeHeaders() ?? '';
    }
}
