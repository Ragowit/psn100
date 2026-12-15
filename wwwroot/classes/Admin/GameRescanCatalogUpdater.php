<?php

declare(strict_types=1);

require_once __DIR__ . '/GameRescanDifferenceTracker.php';
require_once __DIR__ . '/GameRescanProgressReporter.php';
require_once __DIR__ . '/GameRescanGroupDataFetcher.php';
require_once __DIR__ . '/PsnTrophyLookupGroupDataProvider.php';
require_once __DIR__ . '/../Platform.php';
require_once __DIR__ . '/../TrophyMetaRepository.php';
require_once __DIR__ . '/../TrophyImageDirectories.php';
require_once __DIR__ . '/../TrophyImageDownloader.php';
require_once __DIR__ . '/../TrophyCatalogSynchronizer.php';

use Tustin\PlayStation\Client;

/**
 * Refreshes trophy title, group, and trophy catalog rows during admin game rescans.
 */
final readonly class GameRescanCatalogUpdater
{
    public function __construct(
        private PDO $database,
        private TrophyCatalogSynchronizer $trophyCatalogSynchronizer,
        private TrophyMetaRepository $trophyMetaRepository,
        private GameRescanGroupDataFetcher $groupDataFetcher,
        private TrophyImageDirectories $imageDirectories,
        private TrophyImageDownloader $imageDownloader,
    ) {
    }

    /**
     * @return list<mixed>
     */
    public function updateFromPsn(
        Client $client,
        object $trophyTitle,
        string $npCommunicationId,
        GameRescanProgressReporter $progressReporter,
        GameRescanDifferenceTracker $differenceTracker
    ): array {
        $existingTitleInfo = $this->trophyCatalogSynchronizer->fetchExistingTrophyTitleInfo($npCommunicationId);

        // A rescan is an explicit request to refresh the catalog. PSN can return
        // corrected metadata without increasing (and occasionally while reporting
        // an older) set version, so the version must not gate these updates. The
        // service still prevents the stored set_version itself from being downgraded.
        $existingGroupData = $this->trophyCatalogSynchronizer->fetchExistingTrophyGroupData($npCommunicationId);
        $existingTrophyData = $this->trophyCatalogSynchronizer->fetchExistingTrophyData($npCommunicationId);

        $titleDetail = (string) $trophyTitle->detail();
        $titleIconFilename = $this->imageDownloader->downloadMandatoryForRescan(
            $trophyTitle->iconUrl(),
            $this->imageDirectories->title,
            $existingTitleInfo['icon']
        );
        $platforms = $this->buildPlatformList($trophyTitle, $existingTitleInfo['platforms']);

        $differenceTracker->recordTitleChange('Detail', $existingTitleInfo['detail'], $titleDetail);
        $differenceTracker->recordTitleChange('Icon', $existingTitleInfo['icon'], $titleIconFilename);
        $differenceTracker->recordTitleChange('Platforms', $existingTitleInfo['platform'], $platforms);

        $query = $this->database->prepare(
            'UPDATE trophy_title
            SET detail = :detail,
                icon_url = :icon_url,
                platform = :platform
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':detail', $titleDetail, PDO::PARAM_STR);
        $query->bindValue(':icon_url', $titleIconFilename, PDO::PARAM_STR);
        $query->bindValue(':platform', $platforms, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $groupData = $this->groupDataFetcher->fetchGroupData($client, $npCommunicationId);
        $totalSteps = array_reduce(
            $groupData,
            static fn (int $carry, array $data): int => $carry + 1 + count($data['trophies']),
            0
        );

        if ($groupData === []) {
            $progressReporter->notify(70, 'Refreshing trophy details…');

            return [];
        }

        $currentStep = 0;
        $totalGroups = count($groupData);
        $processedGroups = 0;

        foreach ($groupData as $data) {
            $trophyGroup = $data['group'];
            $groupId = (string) $trophyGroup->id();
            $existingGroup = $existingGroupData[$groupId] ?? [
                'name' => null,
                'detail' => null,
                'icon' => null,
            ];

            $groupIconFilename = $this->imageDownloader->downloadMandatoryForRescan(
                $trophyGroup->iconUrl(),
                $this->imageDirectories->group,
                $existingGroup['icon']
            );

            $groupLabel = $progressReporter->describeTrophyGroup($trophyGroup);
            $contextLabel = $groupLabel !== ''
                ? $groupLabel
                : ($existingGroup['name'] ?? ($existingGroup['detail'] ?? $groupId));
            $contextLabel = (string) $contextLabel;
            $incomingGroupName = $trophyGroup->name();
            $groupName = $incomingGroupName !== ''
                ? $incomingGroupName
                : (string) ($existingGroup['name'] ?? '');

            $differenceTracker->recordGroupChange(
                $groupId,
                $contextLabel,
                'Name',
                $existingGroup['name'],
                $groupName
            );
            $differenceTracker->recordGroupChange(
                $groupId,
                $contextLabel,
                'Detail',
                $existingGroup['detail'],
                (string) $trophyGroup->detail()
            );
            $differenceTracker->recordGroupChange(
                $groupId,
                $contextLabel,
                'Icon',
                $existingGroup['icon'],
                $groupIconFilename
            );

            $this->trophyCatalogSynchronizer->upsertTrophyGroup(
                $npCommunicationId,
                (string) $trophyGroup->id(),
                $groupName,
                (string) $trophyGroup->detail(),
                $groupIconFilename,
            );

            $processedGroups++;
            $currentStep++;
            $progressReporter->notifyRange(
                25,
                70,
                $currentStep,
                $totalSteps,
                sprintf(
                    'Refreshing trophy group "%s" (%d/%d groups)',
                    $contextLabel,
                    $processedGroups,
                    $totalGroups
                )
            );

            $groupTrophyCount = count($data['trophies']);
            $processedTrophiesInGroup = 0;

            foreach ($data['trophies'] as $trophy) {
                $orderId = (int) $trophy->id();
                $trophyHidden = (int) $trophy->hidden();
                $existingTrophy = $existingTrophyData[$groupId][$orderId] ?? [
                    'hidden' => null,
                    'type' => null,
                    'name' => null,
                    'detail' => null,
                    'icon' => null,
                    'progress_target_value' => null,
                    'reward_name' => null,
                    'reward_image' => null,
                ];

                $trophyIconFilename = $this->imageDownloader->downloadMandatoryForRescan(
                    $trophy->iconUrl(),
                    $this->imageDirectories->trophy,
                    $existingTrophy['icon']
                );
                $rewardImageFilename = $this->imageDownloader->downloadOptionalForRescan(
                    $trophy->rewardImageUrl(),
                    $this->imageDirectories->reward,
                    $existingTrophy['reward_image']
                );

                $trophyLabel = $progressReporter->describeTrophy($trophy);
                $trophyContextLabel = $trophyLabel !== ''
                    ? $trophyLabel
                    : ($existingTrophy['name'] ?? ('#' . $orderId));
                $trophyContextLabel = (string) $trophyContextLabel;

                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Hidden',
                    $existingTrophy['hidden'],
                    $trophyHidden
                );
                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Type',
                    $existingTrophy['type'],
                    $trophy->type()->value
                );
                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Name',
                    $existingTrophy['name'],
                    $trophy->name()
                );
                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Detail',
                    $existingTrophy['detail'],
                    $trophy->detail()
                );
                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Icon',
                    $existingTrophy['icon'],
                    $trophyIconFilename
                );

                $normalizedProgressTargetValue = null;
                $progressTargetValue = $trophy->progressTargetValue();
                $normalizedProgressTargetValue = $progressTargetValue === ''
                    ? null
                    : (int) $progressTargetValue;

                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Progress Target',
                    $existingTrophy['progress_target_value'],
                    $normalizedProgressTargetValue
                );

                $rewardName = $trophy->rewardName();
                $normalizedRewardName = $rewardName === '' ? null : $rewardName;

                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Reward Name',
                    $existingTrophy['reward_name'],
                    $normalizedRewardName
                );
                $differenceTracker->recordTrophyChange(
                    $groupId,
                    $orderId,
                    $contextLabel,
                    $trophyContextLabel,
                    'Reward Image',
                    $existingTrophy['reward_image'],
                    $rewardImageFilename
                );

                $this->trophyCatalogSynchronizer->upsertTrophy(
                    $npCommunicationId,
                    (string) $trophyGroup->id(),
                    (int) $trophy->id(),
                    (int) $trophy->hidden(),
                    $trophy->type()->value,
                    $trophy->name(),
                    $trophy->detail(),
                    $trophyIconFilename,
                    $normalizedProgressTargetValue,
                    $normalizedRewardName,
                    $rewardImageFilename,
                );
                $this->trophyMetaRepository->ensureExists($npCommunicationId, $trophyGroup->id(), (int) $trophy->id());

                $processedTrophiesInGroup++;
                $currentStep++;
                $progressReporter->notifyRange(
                    25,
                    70,
                    $currentStep,
                    $totalSteps,
                    sprintf(
                        'Refreshing trophy "%s" in group "%s" (%d/%d trophies, group %d/%d)',
                        $trophyContextLabel,
                        $contextLabel,
                        $processedTrophiesInGroup,
                        max(1, $groupTrophyCount),
                        $processedGroups,
                        $totalGroups
                    )
                );
            }
        }

        return array_map(
            static fn (array $data) => $data['group'],
            $groupData
        );
    }

    public static function isSetVersionAtLeastCurrent(string $newVersion, ?string $currentVersion): bool
    {
        $normalizedCurrentVersion = $currentVersion === null ? null : trim($currentVersion);

        if ($normalizedCurrentVersion === null || $normalizedCurrentVersion === '') {
            return true;
        }

        return version_compare(trim($newVersion), $normalizedCurrentVersion, '>=');
    }

    /**
     * @param array<int, string> $existingPlatforms
     */
    private function buildPlatformList(object $trophyTitle, array $existingPlatforms): string
    {
        $platforms = [];
        foreach ($trophyTitle->platform() as $platform) {
            $platformValue = $platform->value;
            if ($platformValue === 'PSPC') {
                $platformValue = Platform::Pc->label();
            }

            $platforms[] = $platformValue;
        }

        $platforms = $platforms
            |> (fn(array $items): array => array_filter($items, static fn(string $platform): bool => $platform !== ''))
            |> array_unique(...)
            |> array_values(...);

        $existingPlatforms = $existingPlatforms
            |> (fn(array $items): array => array_filter($items, static fn(string $platform): bool => $platform !== ''))
            |> array_unique(...)
            |> array_values(...);

        $psVr2 = Platform::PsVr2->label();
        $ps5 = Platform::Ps5->label();
        $psVr = Platform::PsVr->label();
        $ps4 = Platform::Ps4->label();

        if (in_array($psVr2, $existingPlatforms, true)) {
            if (!in_array($psVr2, $platforms, true)) {
                $platforms[] = $psVr2;
            }

            if (!in_array($ps5, $existingPlatforms, true)) {
                $platforms = $platforms
                    |> (fn(array $items): array => array_filter(
                        $items,
                        static fn(string $platform): bool => $platform !== $ps5
                    ))
                    |> array_values(...);
            }
        }

        if (in_array($psVr, $existingPlatforms, true)) {
            if (!in_array($psVr, $platforms, true)) {
                $platforms[] = $psVr;
            }

            if (!in_array($ps4, $existingPlatforms, true)) {
                $platforms = $platforms
                    |> (fn(array $items): array => array_filter(
                        $items,
                        static fn(string $platform): bool => $platform !== $ps4
                    ))
                    |> array_values(...);
            }
        }

        return implode(',', $platforms);
    }
}
