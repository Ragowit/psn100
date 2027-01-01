<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbSubmissionRepository;
use RuntimeException;

/**
 * Handles the actions on the admin IGDB submission queue.
 */
final readonly class IgdbSubmissionAdminPage
{
    public function __construct(
        private IgdbLinkManager $linkManager,
        private IgdbSubmissionRepository $submissions,
    ) {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(IgdbLinkManager::create($database), new IgdbSubmissionRepository($database));
    }

    public function handle(AdminRequest $request): ?AdminNotice
    {
        return $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => AdminNotice::success($this->handleAction($request)))
            : null;
    }

    private function handleAction(AdminRequest $request): string
    {
        $action = IgdbSubmissionAdminAction::tryFrom($request->getPostString('action'));
        $np = $request->getPostString('np_communication_id');

        if ($action === null || preg_match('/^[A-Z0-9_]{1,12}$/', $np) !== 1) {
            throw new RuntimeException('Invalid request.');
        }

        switch ($action) {
            case IgdbSubmissionAdminAction::Accept:
                $igdbGameId = $request->requirePostId('igdb_game_id', 'IGDB ID');
                $this->linkManager->link($np, $igdbGameId, IgdbLinkSource::Suggestion);

                return sprintf(
                    '%s is linked to IGDB ID %d. The data appears after the next IGDB sync.',
                    $np,
                    $igdbGameId
                );
            case IgdbSubmissionAdminAction::Reject:
                $igdbGameId = $request->requirePostId('igdb_game_id', 'IGDB ID');
                $this->linkManager->rejectProposal($np, $igdbGameId);

                return sprintf('IGDB ID %d rejected for %s.', $igdbGameId, $np);
            case IgdbSubmissionAdminAction::Unlink:
                $this->linkManager->unlink($np);
                $this->submissions->deleteForTrophyTitle($np);

                return sprintf('IGDB link removed from %s.', $np);
            case IgdbSubmissionAdminAction::Dismiss:
                $this->submissions->deleteForTrophyTitle($np);

                return sprintf('Submissions for %s dismissed.', $np);
            case IgdbSubmissionAdminAction::DiscardNotFound:
                $this->submissions->deleteNotFound($np);

                return sprintf('Unknown IGDB games discarded for %s.', $np);
        }
    }
}
