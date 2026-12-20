<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PSN100\IpAddressResolver;
use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;
use PSN100\JsonResponseEmitter;
use PSN100\JsonResponseStatus;

/**
 * JSON search for the IGDB filter form on /game:
 * igdb_filter_options.php?relation=developer&q=insom
 */
final readonly class IgdbFilterOptionsController
{
    public function __construct(
        private IgdbFilterOptionRepository $repository,
        private JsonResponseEmitter $jsonResponder,
        private ?IpRateLimitService $rateLimitService = null,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     * @param array<string, mixed> $serverParameters
     */
    public function handle(array $queryParameters, array $serverParameters): void
    {
        $relationKey = $queryParameters['relation'] ?? null;
        $relation = is_string($relationKey) ? IgdbRelation::tryFromQueryKey($relationKey) : null;
        if ($relation === null) {
            $this->respondError('Unknown filter.', 400);

            return;
        }

        $term = $queryParameters['q'] ?? null;
        $term = is_string($term) ? trim($term) : '';
        $length = mb_strlen($term);
        if (
            !mb_check_encoding($term, 'UTF-8')
            || $length < IgdbFilterOptionRepository::MIN_SEARCH_LENGTH
            || $length > IgdbFilterOptionRepository::MAX_SEARCH_LENGTH
        ) {
            $this->respondError(sprintf(
                'Type %d to %d characters.',
                IgdbFilterOptionRepository::MIN_SEARCH_LENGTH,
                IgdbFilterOptionRepository::MAX_SEARCH_LENGTH
            ), 400);

            return;
        }

        if (
            $this->rateLimitService !== null
            && !$this->rateLimitService->checkAndRecord(
                IpAddressResolver::resolveFromServer($serverParameters),
                IpRateLimitBucket::IgdbFilterSearch
            )
        ) {
            $this->respondError('Too many searches. Please wait a moment and try again.', 429);

            return;
        }

        try {
            $options = $this->repository->search($relation, $term);
        } catch (\Throwable $exception) {
            error_log('IGDB filter search failed: ' . $exception->getMessage());
            $this->respondError('The search is not available right now.', 500);

            return;
        }

        $this->jsonResponder->respond([
            'status' => JsonResponseStatus::Ok->value,
            'options' => $options,
        ]);
    }

    private function respondError(string $message, int $statusCode): void
    {
        $this->jsonResponder->respond([
            'status' => JsonResponseStatus::Error->value,
            'message' => $message,
        ], $statusCode);
    }
}
