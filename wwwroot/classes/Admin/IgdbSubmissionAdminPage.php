<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbSubmissionRepository;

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

    /**
     * @param array<string, mixed> $postData
     * @return array{success: ?string, error: ?string}
     */
    public function handlePost(array $postData): array
    {
        $action = is_string($postData['action'] ?? null)
            ? IgdbSubmissionAdminAction::tryFrom($postData['action'])
            : null;
        $np = is_string($postData['np_communication_id'] ?? null) ? trim($postData['np_communication_id']) : '';

        if ($action === null || preg_match('/^[A-Z0-9_]{1,12}$/', $np) !== 1) {
            return ['success' => null, 'error' => 'Invalid request.'];
        }

        $igdbGameId = $this->parseId($postData['igdb_game_id'] ?? null);

        switch ($action) {
            case IgdbSubmissionAdminAction::Accept:
                if ($igdbGameId === null) {
                    return ['success' => null, 'error' => 'Invalid IGDB ID.'];
                }

                $this->linkManager->link($np, $igdbGameId, IgdbLinkSource::Suggestion);

                return [
                    'success' => sprintf(
                        '%s is linked to IGDB ID %d. The data appears after the next IGDB sync.',
                        $np,
                        $igdbGameId
                    ),
                    'error' => null,
                ];
            case IgdbSubmissionAdminAction::Reject:
                if ($igdbGameId === null) {
                    return ['success' => null, 'error' => 'Invalid IGDB ID.'];
                }

                $this->linkManager->rejectProposal($np, $igdbGameId);

                return ['success' => sprintf('IGDB ID %d rejected for %s.', $igdbGameId, $np), 'error' => null];
            case IgdbSubmissionAdminAction::Unlink:
                $this->linkManager->unlink($np);
                $this->submissions->deleteForTrophyTitle($np);

                return ['success' => sprintf('IGDB link removed from %s.', $np), 'error' => null];
            case IgdbSubmissionAdminAction::Dismiss:
                $this->submissions->deleteForTrophyTitle($np);

                return ['success' => sprintf('Submissions for %s dismissed.', $np), 'error' => null];
            case IgdbSubmissionAdminAction::DiscardNotFound:
                $this->submissions->deleteNotFound($np);

                return ['success' => sprintf('Unknown IGDB games discarded for %s.', $np), 'error' => null];
        }
    }

    private function parseId(mixed $value): ?int
    {
        if (!is_string($value) || !ctype_digit($value) || strlen($value) > 10) {
            return null;
        }

        $id = (int) $value;

        return $id > 0 && $id <= 4294967295 ? $id : null;
    }
}
