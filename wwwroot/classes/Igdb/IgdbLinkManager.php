<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PSN100\DatabaseTransaction;
use PSN100\GameName\GameRenamer;

/**
 * Changes a trophy list's IGDB link and keeps rejections and submissions in step:
 * a replaced or removed IGDB game is remembered as rejected for the list, and
 * submissions the change answers are removed.
 */
final readonly class IgdbLinkManager
{
    public function __construct(
        private PDO $database,
        private IgdbLinkRepository $links,
        private IgdbRejectionRepository $rejections,
        private IgdbSubmissionRepository $submissions,
        private GameRenamer $gameRenamer,
    ) {
    }

    #[\NoDiscard]
    public static function create(PDO $database): self
    {
        return new self(
            $database,
            new IgdbLinkRepository($database),
            new IgdbRejectionRepository($database),
            new IgdbSubmissionRepository($database),
            new GameRenamer($database),
        );
    }

    public function findLink(string $npCommunicationId): ?IgdbLink
    {
        return $this->links->find($npCommunicationId);
    }

    /**
     * Links the list to $igdbGameId and clears its open submissions.
     */
    public function link(string $npCommunicationId, int $igdbGameId, IgdbLinkSource $source): void
    {
        DatabaseTransaction::run($this->database, function () use ($npCommunicationId, $igdbGameId, $source): void {
            $current = $this->links->find($npCommunicationId);
            if ($current !== null && $current->igdbGameId !== $igdbGameId) {
                $this->rejections->add($npCommunicationId, $current->igdbGameId);
            }

            $this->rejections->remove($npCommunicationId, $igdbGameId);
            $this->links->save($npCommunicationId, $igdbGameId, $source);
            $this->submissions->deleteForTrophyTitle($npCommunicationId);
        });
    }

    /**
     * Links the list after an automatic match, and writes its name as IGDB does.
     *
     * @return bool false when someone has linked the list or suggested a game for it meanwhile; theirs stands
     */
    public function linkAutomatically(string $npCommunicationId, int $igdbGameId, string $igdbName): bool
    {
        return DatabaseTransaction::run(
            $this->database,
            function () use ($npCommunicationId, $igdbGameId, $igdbName): bool {
                if (!$this->links->insertIfUnclaimed($npCommunicationId, $igdbGameId, IgdbLinkSource::Automatic)) {
                    return false;
                }

                $this->gameRenamer->renameAfterIgdb($npCommunicationId, $igdbName);

                return true;
            }
        );
    }

    /**
     * Removes the list's link, remembers the game as rejected and clears wrong-link reports.
     */
    public function unlink(string $npCommunicationId): void
    {
        DatabaseTransaction::run($this->database, function () use ($npCommunicationId): void {
            $current = $this->links->find($npCommunicationId);
            if ($current === null) {
                return;
            }

            $this->rejections->add($npCommunicationId, $current->igdbGameId);
            $this->links->remove($npCommunicationId);
            $this->submissions->deleteForTrophyTitle($npCommunicationId, IgdbSubmissionKind::WrongLink);
        });
    }

    /**
     * Turns down one proposed game for the list and clears the submissions that named it.
     */
    public function rejectProposal(string $npCommunicationId, int $igdbGameId): void
    {
        DatabaseTransaction::run($this->database, function () use ($npCommunicationId, $igdbGameId): void {
            if ($this->links->find($npCommunicationId)?->igdbGameId === $igdbGameId) {
                // Rejecting the linked game is "Remove current link", not a proposal.
                return;
            }

            $this->rejections->add($npCommunicationId, $igdbGameId);
            $this->submissions->deleteProposals($npCommunicationId, $igdbGameId);
        });
    }
}
