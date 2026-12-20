<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;

/**
 * Handles visitors' IGDB suggestions (list without a link) and wrong-link
 * reports (list with a link) from the game's IGDB page.
 */
final readonly class IgdbSubmissionService
{
    public function __construct(
        private IgdbLinkRepository $links,
        private IgdbRejectionRepository $rejections,
        private IgdbSubmissionRepository $submissions,
        private ?IpRateLimitService $rateLimitService = null,
    ) {
    }

    #[\NoDiscard]
    public function resolveTarget(string $npCommunicationId, ?string $parentNpCommunicationId): IgdbSubmissionTarget
    {
        $ownLink = $this->links->find($npCommunicationId);
        if ($ownLink !== null || $parentNpCommunicationId === null || $parentNpCommunicationId === '') {
            return new IgdbSubmissionTarget($npCommunicationId, $ownLink);
        }

        return new IgdbSubmissionTarget($parentNpCommunicationId, $this->links->find($parentNpCommunicationId));
    }

    public function handle(IgdbSubmissionTarget $target, IgdbSubmissionRequest $request): ?IgdbSubmissionResult
    {
        if (!$request->submitted) {
            return null;
        }

        if (!$request->hasValidCsrfToken()) {
            return IgdbSubmissionResult::error('Your session has expired. Please reload the page and try again.');
        }

        $reference = null;
        if ($request->reference !== '') {
            $reference = IgdbReference::tryParse($request->reference);
            if ($reference === null) {
                return IgdbSubmissionResult::error(
                    "Enter an IGDB ID or a link to the game's page on igdb.com, like "
                    . 'https://www.igdb.com/games/bloodborne.'
                );
            }
        }

        $link = $target->link;
        if ($link === null && $reference === null) {
            return IgdbSubmissionResult::error(
                "Enter an IGDB ID or a link to the game's page on igdb.com."
            );
        }

        if ($link !== null && $reference?->id === $link->igdbGameId) {
            return IgdbSubmissionResult::error('That is the IGDB game this list is already linked to.');
        }

        if ($reference?->id !== null && $this->rejections->isRejected($target->npCommunicationId, $reference->id)) {
            return IgdbSubmissionResult::error(
                "That IGDB game has already been reviewed and doesn't match this trophy list."
            );
        }

        if (
            $this->rateLimitService !== null
            && !$this->rateLimitService->checkAndRecord($request->ipAddress, IpRateLimitBucket::IgdbSubmission)
        ) {
            return IgdbSubmissionResult::error('Too many submissions. Please wait a moment and try again.');
        }

        $kind = $link === null ? IgdbSubmissionKind::Suggestion : IgdbSubmissionKind::WrongLink;
        $created = $this->submissions->create(
            $target->npCommunicationId,
            $kind,
            $reference,
            $link?->igdbGameId,
            $request->ipAddress
        );

        if (!$created) {
            return IgdbSubmissionResult::error(
                'You have already sent something for this game. An admin will review it soon.'
            );
        }

        return IgdbSubmissionResult::success(
            $kind === IgdbSubmissionKind::Suggestion
                ? 'Thanks! An admin will review your suggestion.'
                : 'Thanks for the report! An admin will review it.'
        );
    }
}
