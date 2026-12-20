<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Open visitor submissions for one trophy list, as shown in the admin queue.
 */
final readonly class IgdbSubmissionQueueEntry
{
    /**
     * @param list<IgdbSubmissionProposal> $proposals
     */
    public function __construct(
        public string $npCommunicationId,
        public int $gameId,
        public string $gameName,
        public string $platform,
        public ?int $linkedIgdbGameId,
        public ?string $linkedIgdbName,
        public ?string $linkedIgdbUrl,
        public array $proposals,
        public int $noMatchReports,
        public string $firstSubmittedAt,
    ) {
    }
}
