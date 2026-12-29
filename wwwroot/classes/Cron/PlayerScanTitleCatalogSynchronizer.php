<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\Admin\PsnGameLookupService;
use PSN100\GameAvailabilityStatus;
use PSN100\Image\PsnImageResolver;
use PSN100\ImageHashCalculator;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyCatalogSynchronizer;
use PSN100\TrophyImageDirectories;
use PSN100\TrophyImageDownloader;
use PSN100\TrophyMetaRepository;
use PSN100\TrophyTitleNameFormatter;
use PSN100\TrophyType;
use Throwable;

/**
 * Persists trophy catalog rows for a single title during player scans.
 *
 * Encapsulates per-title catalog synchronization that was previously embedded in
 * ThirtyMinuteCronJob.
 */
final readonly class PlayerScanTitleCatalogSynchronizer
{
    private const int MAX_VERIFICATION_ATTEMPTS = 3;
    private const int VERIFICATION_RETRY_DELAY_SECONDS = 5;
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /**
     * @param null|\Closure(string, PsnClient): array<string, mixed> $trophyDataFetcher
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private PDO $database,
        private Psn100Logger $logger,
        private ?PsnGameLookupService $psnGameLookupService = null,
        private ?TrophyImageDirectories $imageDirectories = null,
        private ?TrophyImageDownloader $imageDownloader = null,
        private ?TrophyTitleNameFormatter $trophyTitleNameFormatter = null,
        private ?TrophyCatalogSynchronizer $trophyCatalogSynchronizer = null,
        private ?PlayerScanTitleMetadataHelper $titleMetadataHelper = null,
        private ?TrophyMetaRepository $trophyMetaRepository = null,
        private ?PlayerScanCatalogSideEffects $catalogSideEffects = null,
        private ?\Closure $trophyDataFetcher = null,
        private ?PlayerScanTitleHeaderSynchronizer $titleHeaderSynchronizer = null,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    /**
     * @param UserTrophyTitle $trophyTitle
     * @param PsnClient $client
     * @param PsnClient $verificationClient
     */
    public function synchronizeCatalog(
        object $trophyTitle,
        object $client,
        object $verificationClient,
    ): PlayerScanTitleCatalogSyncResult {
        $npid = (string) $trophyTitle->npCommunicationId();
        $newTrophies = false;
        $groupDataChanged = false;
        $trophyDataChanged = false;
        $titleId = null;
        $directories = $this->directories();

        $trophyData = $this->fetchVerifiedTrophyData($trophyTitle, $client, $verificationClient);
        if ($trophyData === null) {
            return PlayerScanTitleCatalogSyncResult::restartScan();
        }

        $verifiedTitle = VerifiedTrophyTitle::fromTrophyData($npid, $trophyData);
        if ($verifiedTitle === null) {
            $this->logger->log(sprintf(
                'Trophy data for %s (%s) did not include complete title metadata. Restarting scan without inserting '
                . 'it.',
                $trophyTitle->name(),
                $npid,
            ));

            return PlayerScanTitleCatalogSyncResult::restartScan();
        }

        $listDifferences = $verifiedTitle->describeDifferences($trophyTitle);
        if ($listDifferences !== []) {
            $this->logger->log(sprintf(
                'The player\'s trophy list returned different title data than the trophy groups for %s (%s). Using the '
                . 'data verified by two workers. Differences: %s',
                $verifiedTitle->name,
                $npid,
                implode('; ', $listDifferences),
            ));
        }

        // No catalog write may happen until two independently authenticated workers
        // have returned the same payload, and only data from that payload is written.
        $headerSyncResult = $this->titleHeaderSynchronizer()->sync($verifiedTitle);
        $titleDataChanged = $headerSyncResult->titleDataChanged;
        $titleNeedsUpdate = $headerSyncResult->titleNeedsUpdate;
        $isNewTitle = $headerSyncResult->isNewTitle;

        $trophyGroups = $trophyData['trophyGroups'] ?? [];
        if (!is_array($trophyGroups)) {
            $trophyGroups = [];
        }

        $topLevelTrophies = $trophyData['trophies'] ?? [];
        if (!is_array($topLevelTrophies)) {
            $topLevelTrophies = [];
        }

        $fallbackGroupTrophies = [];
        foreach ($topLevelTrophies as $topLevelTrophy) {
            if (!is_array($topLevelTrophy)) {
                continue;
            }

            $topLevelTrophyGroupId = (string) ($topLevelTrophy['trophyGroupId'] ?? '');
            if ($topLevelTrophyGroupId === '') {
                continue;
            }

            $fallbackGroupTrophies[$topLevelTrophyGroupId][] = $topLevelTrophy;
        }

        foreach ($trophyGroups as $trophyGroup) {
            if (!is_array($trophyGroup)) {
                continue;
            }

            $trophyGroupId = (string) ($trophyGroup['trophyGroupId'] ?? '');
            if ($trophyGroupId === '') {
                continue;
            }

            $trophyGroupName = (string) ($trophyGroup['trophyGroupName'] ?? '');
            $trophyGroupDetail = (string) ($trophyGroup['trophyGroupDetail'] ?? '');
            $trophyGroupIconUrl = (string) ($trophyGroup['trophyGroupIconUrl'] ?? '');
            $groupNewTrophies = false;
            $existingGroup = $this->catalogSynchronizer()->fetchExistingTrophyGroup($npid, $trophyGroupId);

            $previousGroupIconFilename = $existingGroup['icon_url'] ?? null;
            $groupIconFilename = $previousGroupIconFilename;
            $groupIconMissing = $groupIconFilename === null
                || !file_exists($directories->group . $groupIconFilename);

            $groupNeedsUpdate = $existingGroup === null
                || $existingGroup['name'] !== $trophyGroupName
                || $existingGroup['detail'] !== $trophyGroupDetail;

            if ($existingGroup === null || $groupNeedsUpdate || $groupIconMissing || $titleNeedsUpdate) {
                $groupIconFilename = $this->downloader()->downloadMandatoryForScan(
                    $trophyGroupIconUrl,
                    $directories->group,
                    sprintf('trophy group icon for "%s" (%s/%s)', $trophyGroupName, $npid, $trophyGroupId),
                    $previousGroupIconFilename
                );
            }

            if ($existingGroup === null || $groupNeedsUpdate || $groupIconMissing || $titleNeedsUpdate) {
                $groupAffectedRows = $this->catalogSynchronizer()->upsertTrophyGroup(
                    $npid,
                    $trophyGroupId,
                    $trophyGroupName,
                    $trophyGroupDetail,
                    $groupIconFilename,
                );

                if ($groupAffectedRows > 0) {
                    $groupDataChanged = true;
                }
            }

            $groupTrophies = $trophyGroup['trophies'] ?? [];
            if (!is_array($groupTrophies)) {
                $groupTrophies = [];
            }

            if ($groupTrophies === [] && isset($fallbackGroupTrophies[$trophyGroupId])) {
                $groupTrophies = $fallbackGroupTrophies[$trophyGroupId];
            }

            if ($groupTrophies === []) {
                $this->logger->log(sprintf(
                    'Unable to sync trophies for %s (%s/%s): trophy group payload did not include any trophies.',
                    $verifiedTitle->name,
                    $npid,
                    $trophyGroupId
                ));

                return PlayerScanTitleCatalogSyncResult::restartScan();
            }

            foreach ($groupTrophies as $trophy) {
                if (!is_array($trophy)) {
                    continue;
                }

                $rawTrophyOrderId = $trophy['trophyId'] ?? null;
                if (!is_numeric($rawTrophyOrderId)) {
                    continue;
                }

                $trophyOrderId = (int) $rawTrophyOrderId;
                if ($trophyOrderId < 0) {
                    continue;
                }

                $existingTrophy = $this->catalogSynchronizer()->fetchExistingTrophy(
                    $npid,
                    $trophyGroupId,
                    $trophyOrderId,
                );

                $trophyHidden = (int) ($trophy['trophyHidden'] ?? 0);

                $rawProgressTargetValue = $trophy['trophyProgressTargetValue'] ?? null;

                $existingProgressTargetValue = null;
                $existingRewardName = null;
                $existingRewardImageFilename = null;
                $existingIconFilename = null;

                if ($existingTrophy !== null) {
                    $existingProgressTargetValue = $existingTrophy['progress_target_value'] === null
                        ? null
                        : (int) $existingTrophy['progress_target_value'];
                    $existingRewardName = $existingTrophy['reward_name'];
                    $existingRewardImageFilename = $existingTrophy['reward_image_url'];
                    $existingIconFilename = $existingTrophy['icon_url'];
                }

                $progressTargetValue = $rawProgressTargetValue === null || $rawProgressTargetValue === ''
                    ? null
                    : (int) $rawProgressTargetValue;

                $rewardName = (string) ($trophy['trophyRewardName'] ?? '');
                $rewardName = $rewardName === '' ? null : $rewardName;

                $rewardImageUrl = $trophy['trophyRewardImageUrl'] ?? null;
                $rewardImageShouldBeNull = $rewardImageUrl === null || $rewardImageUrl === '';

                $trophyType = TrophyType::fromMixed($trophy['trophyType'] ?? null);
                $trophyTypeEnumValue = $trophyType->value;

                $trophyName = (string) ($trophy['trophyName'] ?? '');
                $trophyDetail = (string) ($trophy['trophyDetail'] ?? '');
                $trophyIconUrl = (string) ($trophy['trophyIconUrl'] ?? '');

                $existingTrophyType = $existingTrophy === null
                    ? null
                    : TrophyType::fromMixed($existingTrophy['type'] ?? null);

                $trophyNeedsUpdate = $existingTrophy === null
                    || (int) ($existingTrophy['hidden'] ?? -1) !== $trophyHidden
                    || $existingTrophyType !== $trophyType
                    || ($existingTrophy['name'] ?? '') !== $trophyName
                    || ($existingTrophy['detail'] ?? '') !== $trophyDetail
                    || $existingProgressTargetValue !== $progressTargetValue
                    || ($existingRewardName !== $rewardName)
                    || ($rewardImageShouldBeNull && $existingRewardImageFilename !== null)
                    || (!$rewardImageShouldBeNull && $existingRewardImageFilename === null);

                $iconMissing = $existingIconFilename === null
                    || !file_exists($directories->trophy . $existingIconFilename);

                $previousIconFilename = $existingIconFilename;

                if (
                    $existingTrophy === null
                    || $trophyNeedsUpdate
                    || $iconMissing
                    || $groupNeedsUpdate
                    || $titleNeedsUpdate
                ) {
                    $trophyIconFilename = $this->downloader()->downloadMandatoryForScan(
                        $trophyIconUrl,
                        $directories->trophy,
                        sprintf(
                            'trophy icon for "%s" (%s/%s/%d)',
                            $trophyName,
                            $npid,
                            $trophyGroupId,
                            $trophyOrderId
                        ),
                        $previousIconFilename
                    );
                } else {
                    $trophyIconFilename = $existingIconFilename;
                }

                $rewardImageMissing = false;

                if ($rewardImageShouldBeNull) {
                    $rewardImageFilename = null;
                } else {
                    $rewardImageMissing = $existingRewardImageFilename === null
                        || !file_exists($directories->reward . $existingRewardImageFilename);

                    if (
                        $existingTrophy === null
                        || $trophyNeedsUpdate
                        || $rewardImageMissing
                        || $groupNeedsUpdate
                        || $titleNeedsUpdate
                    ) {
                        $rewardImageFilename = $this->downloader()->downloadOptionalForScan(
                            $rewardImageUrl === null ? '' : (string) $rewardImageUrl,
                            $directories->reward,
                            sprintf(
                                'reward image for "%s" (%s/%s/%d)',
                                $trophyName,
                                $npid,
                                $trophyGroupId,
                                $trophyOrderId
                            ),
                            $existingRewardImageFilename
                        );
                    } else {
                        $rewardImageFilename = $existingRewardImageFilename;
                    }
                }

                $shouldUpsertTrophy = $existingTrophy === null
                    || $trophyNeedsUpdate
                    || $iconMissing
                    || (!$rewardImageShouldBeNull && $rewardImageMissing);

                if ($shouldUpsertTrophy) {
                    $trophyAffectedRows = $this->catalogSynchronizer()->upsertTrophy(
                        $npid,
                        $trophyGroupId,
                        $trophyOrderId,
                        $trophyHidden,
                        $trophyTypeEnumValue,
                        $trophyName,
                        $trophyDetail,
                        $trophyIconFilename,
                        $progressTargetValue,
                        $rewardName,
                        $rewardImageFilename,
                    );

                    if ($trophyAffectedRows > 0) {
                        $trophyDataChanged = true;
                    }

                    if ($trophyAffectedRows === 1) {
                        $newTrophies = true;
                        $groupNewTrophies = true;
                    }
                }

                $this->trophyMetaRepository()->ensureExists($npid, $trophyGroupId, $trophyOrderId);
            }

            if ($groupNewTrophies) {
                $query = $this->database->prepare('SELECT status
                    FROM   trophy_title_meta
                    WHERE  np_communication_id = :np_communication_id ');
                $query->bindValue(':np_communication_id', $npid, PDO::PARAM_STR);
                $query->execute();
                $status = $query->fetchColumn();
                if (GameAvailabilityStatus::fromInt((int) $status) === GameAvailabilityStatus::MERGED) {
                    $this->logger->log(sprintf(
                        'New trophies added for %s. %s, %s, %s',
                        $verifiedTitle->name,
                        $npid,
                        $trophyGroupId,
                        $trophyGroupName
                    ));
                } else {
                    $this->logger->log(sprintf(
                        'SET VERSION for %s. %s, %s, %s',
                        $verifiedTitle->name,
                        $npid,
                        $trophyGroupId,
                        $trophyGroupName
                    ));
                }
            }
        }

        $sideEffectResult = $this->catalogSideEffects()->applyAfterCatalogSync(
            $npid,
            $titleDataChanged,
            $groupDataChanged,
            $trophyDataChanged,
            $isNewTitle,
            $newTrophies,
            $titleId,
        );

        return PlayerScanTitleCatalogSyncResult::synced(
            $newTrophies,
            $isNewTitle,
            $sideEffectResult->titleId,
            $sideEffectResult->mergeParentsToRecompute,
        );
    }

    /**
     * Fetches the title's trophy data with both workers until they agree, at most three times.
     *
     * Sony sometimes gives one of them a deviating answer, and usually the right one seconds later.
     * Both are therefore asked again before the player's whole scan has to start over, and only a
     * lasting difference is logged.
     *
     * @param UserTrophyTitle $trophyTitle
     * @param PsnClient $client
     * @param PsnClient $verificationClient
     * @return array<string, mixed>|null Null when the workers did not agree, or could not fetch the data.
     */
    private function fetchVerifiedTrophyData(object $trophyTitle, object $client, object $verificationClient): ?array
    {
        $npid = (string) $trophyTitle->npCommunicationId();
        $attempt = 1;

        while (true) {
            try {
                $trophyData = $this->fetchTrophyData($npid, $client);
                $verificationTrophyData = $this->fetchTrophyData($npid, $verificationClient);
            } catch (Throwable $exception) {
                // TODO: Log this error in a way that doesn't spam the logs, but still allows us to see it if it
                // happens frequently.
                // $this->logger->log(sprintf(
                //     'Unable to fetch trophy data for %s (%s): %s',
                //     $trophyTitle->name(),
                //     $npid,
                //     $exception->getMessage()
                // ));

                return null;
            }

            $canonicalTrophyData = $this->canonicalizeApiData($trophyData);
            $canonicalVerificationData = $this->canonicalizeApiData($verificationTrophyData);
            if ($canonicalTrophyData === $canonicalVerificationData) {
                return $trophyData;
            }

            if ($attempt >= self::MAX_VERIFICATION_ATTEMPTS) {
                $this->logger->log(sprintf(
                    'Trophy data fetched by two workers did not match for %s (%s). Restarting scan without inserting '
                    . 'it. Differences in the last of %d attempts: %s. Responses to the first worker: %s. Responses '
                    . 'to the second worker: %s',
                    $trophyTitle->name(),
                    $npid,
                    $attempt,
                    implode('; ', TrophyPayloadDifference::describe($canonicalTrophyData, $canonicalVerificationData)),
                    $this->describeRecentResponses($client),
                    $this->describeRecentResponses($verificationClient),
                ));

                return null;
            }

            $attempt++;
            ($this->sleeper)(self::VERIFICATION_RETRY_DELAY_SECONDS);
        }
    }

    /**
     * @param PsnClient $client
     * @return array<string, mixed>
     */
    private function fetchTrophyData(string $npCommunicationId, object $client): array
    {
        if ($this->trophyDataFetcher !== null) {
            return ($this->trophyDataFetcher)($npCommunicationId, $client);
        }

        return $this->psnGameLookup()->fetchTrophyDataForNpCommunicationId($npCommunicationId, $client);
    }

    private function describeRecentResponses(object $client): string
    {
        return $client instanceof PsnClient ? $client->describeRecentResponses() : '';
    }

    /**
     * Ignore JSON object key order and the order of groups and trophies, which are
     * identified by their id and never stored by position. Everything else must match.
     *
     * @param array<string|int, mixed> $data
     * @return array<string|int, mixed>
     */
    private function canonicalizeApiData(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $idField = match ($key) {
                    'trophyGroups' => 'trophyGroupId',
                    'trophies' => 'trophyId',
                    default => null,
                };
                $data[$key] = $this->canonicalizeApiData(
                    $idField === null ? $value : $this->keyById($value, $idField)
                );
            }
        }

        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        return $data;
    }

    /**
     * @param array<string|int, mixed> $items
     * @return array<string|int, mixed> The items unchanged when an id is missing or used twice.
     */
    private function keyById(array $items, string $idField): array
    {
        $keyed = [];
        foreach ($items as $item) {
            $id = is_array($item) ? ($item[$idField] ?? null) : null;
            if (!is_string($id) && !is_int($id)) {
                return $items;
            }

            $keyed['id ' . $id] = $item;
        }

        return count($keyed) === count($items) ? $keyed : $items;
    }

    private function psnGameLookup(): PsnGameLookupService
    {
        return $this->psnGameLookupService ?? PsnGameLookupService::fromDatabase($this->database);
    }

    private function directories(): TrophyImageDirectories
    {
        return $this->imageDirectories ?? TrophyImageDirectories::productionDefault();
    }

    private function downloader(): TrophyImageDownloader
    {
        return $this->imageDownloader ?? new TrophyImageDownloader(
            new ImageHashCalculator(),
            function (string $message): void {
                $this->logger->log($message);
            },
            imageResolver: PsnImageResolver::fromDatabase($this->database),
        );
    }

    private function titleHeaderSynchronizer(): PlayerScanTitleHeaderSynchronizer
    {
        return $this->titleHeaderSynchronizer ?? new PlayerScanTitleHeaderSynchronizer(
            $this->database,
            $this->catalogSynchronizer(),
            $this->directories(),
            $this->downloader(),
            $this->trophyTitleNameFormatter,
            $this->titleMetadataHelper,
        );
    }

    private function catalogSynchronizer(): TrophyCatalogSynchronizer
    {
        return $this->trophyCatalogSynchronizer ?? new TrophyCatalogSynchronizer($this->database);
    }

    private function trophyMetaRepository(): TrophyMetaRepository
    {
        return $this->trophyMetaRepository ?? new TrophyMetaRepository($this->database);
    }

    private function catalogSideEffects(): PlayerScanCatalogSideEffects
    {
        return $this->catalogSideEffects ?? new PlayerScanCatalogSideEffects($this->database);
    }
}
