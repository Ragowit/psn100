<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use PSN100\NpServiceName;

/**
 * An entry in a player's trophy list.
 */
final readonly class UserTrophyTitle
{
    /**
     * @param list<string> $platforms
     */
    public function __construct(
        private PsnTrophyClient $client,
        private string $accountId,
        private string $npCommunicationId,
        private string $npServiceName,
        private string $name,
        private string $detail,
        private string $iconUrl,
        private string $setVersion,
        private array $platforms,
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
        PsnTrophyClient $client,
        string $accountId,
        PsnPayload $title,
        ?PsnHttpResponse $response = null,
    ): self {
        $platforms = $title->string('trophyTitlePlatform');

        return new self(
            $client,
            $accountId,
            $title->requiredString('npCommunicationId'),
            $title->requiredString('npServiceName'),
            $title->string('trophyTitleName'),
            $title->string('trophyTitleDetail'),
            $title->string('trophyTitleIconUrl'),
            $title->string('trophySetVersion'),
            $platforms === '' ? [] : explode(',', $platforms),
            $title->string('lastUpdatedDateTime'),
            $response,
        );
    }

    public function npCommunicationId(): string
    {
        return $this->npCommunicationId;
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * PS5 titles have no detail.
     */
    public function detail(): string
    {
        return $this->npServiceName === NpServiceName::Trophy2->value ? '' : $this->detail;
    }

    public function iconUrl(): string
    {
        return $this->iconUrl;
    }

    public function trophySetVersion(): string
    {
        return $this->setVersion;
    }

    /**
     * @return list<string> Sony's own labels, e.g. PSVITA and PSPC.
     */
    public function platforms(): array
    {
        return $this->platforms;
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
