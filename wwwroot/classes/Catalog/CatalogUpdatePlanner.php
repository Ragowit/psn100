<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PSN100\CommaSeparatedValues;
use PSN100\Image\PsnImageType;
use PSN100\Platform;
use PSN100\PlayStation\PsnTitle;
use PSN100\PlayStation\PsnTrophy;
use PSN100\PlayStation\PsnTrophyGroup;
use PSN100\TrophyTitleNameFormatter;

/**
 * Compares a title from Sony with what the catalog has, and downloads the pictures that are needed.
 *
 * A scan comes by for every player who has the title, so it only asks for pictures that can have changed. A
 * rescan is a person's order to fetch everything again. Neither changes the name, which a person may have
 * corrected.
 */
final readonly class CatalogUpdatePlanner
{
    public function __construct(
        private TitlePictures $pictures,
        private TrophyTitleNameFormatter $nameFormatter = new TrophyTitleNameFormatter(),
    ) {
    }

    /**
     * @param \Closure(int, int, string): void $onProgress receives how many groups and trophies are done, how many
     *     there are, and the name of the latest
     */
    public function plan(PsnTitle $title, StoredTitle $stored, bool $isRescan, \Closure $onProgress): CatalogUpdate
    {
        $total = count($title->groups) + array_sum(array_map(
            static fn (PsnTrophyGroup $group): int => count($group->trophies),
            $title->groups
        ));
        $done = 0;
        $groups = [];
        $trophies = [];

        $titleRow = $this->titleRow($title, $stored->title, $isRescan);
        $titleHasChanged = $isRescan || CatalogUpdate::findChanges($titleRow, $stored->title) !== [];
        $titleRow['icon_url'] = $this->pictures->resolve(
            PsnImageType::Title,
            $title->iconUrl,
            sprintf('title icon for "%s" (%s)', $title->name, $title->npCommunicationId),
            self::filename($stored->title, 'icon_url'),
            $titleHasChanged
        );

        foreach ($title->groups as $group) {
            $storedGroup = $stored->groups[$group->id] ?? null;
            $groupRow = [
                'name' => $group->name !== '' ? $group->name : $storedGroup['name'] ?? '',
                'detail' => $group->detail,
            ];
            $groupHasChanged = $titleHasChanged || CatalogUpdate::findChanges($groupRow, $storedGroup) !== [];
            $groupPath = $title->npCommunicationId . '/' . $group->id;
            $groupRow['icon_url'] = $this->pictures->resolve(
                PsnImageType::Group,
                $group->iconUrl,
                sprintf('trophy group icon for "%s" (%s)', $group->name, $groupPath),
                self::filename($storedGroup, 'icon_url'),
                $groupHasChanged
            );
            $groups[$group->id] = $groupRow;
            $onProgress(++$done, $total, $group->name);

            foreach ($group->trophies as $trophy) {
                $trophies[$trophy->id] = $this->trophyRow(
                    $trophy,
                    $group->id,
                    $groupPath,
                    $stored->trophies[$trophy->id] ?? null,
                    $groupHasChanged
                );
                $onProgress(++$done, $total, $trophy->name);
            }
        }

        return new CatalogUpdate($stored, $titleRow, $groups, $trophies);
    }

    /**
     * Sony can correct a title without a new set version, or give an old version for a while. A scan does not
     * take the detail from an older version than the stored one, but a rescan does.
     *
     * @param array<string, int|string|null>|null $stored
     * @return array<string, int|string|null>
     */
    private function titleRow(PsnTitle $title, ?array $stored, bool $isRescan): array
    {
        if ($stored === null) {
            return [
                'name' => $this->nameFormatter->format($title->name),
                'detail' => $title->detail,
                'platform' => implode(',', $title->platforms),
                'set_version' => $title->setVersion,
            ];
        }

        $isOlder = version_compare($title->setVersion, (string) $stored['set_version'], '<');

        return [
            'detail' => $isOlder && !$isRescan ? $stored['detail'] : $title->detail,
            'platform' => $isRescan
                ? self::mergePlatforms($title->platforms, (string) $stored['platform'])
                : $stored['platform'],
            'set_version' => $isOlder ? $stored['set_version'] : $title->setVersion,
        ];
    }

    /**
     * @param array<string, int|string|null>|null $stored
     * @return array<string, int|string|null>
     */
    private function trophyRow(
        PsnTrophy $trophy,
        string $groupId,
        string $groupPath,
        ?array $stored,
        bool $groupHasChanged,
    ): array {
        $row = [
            'group_id' => $groupId,
            'hidden' => (int) $trophy->hidden,
            'type' => $trophy->type->value,
            'name' => $trophy->name,
            'detail' => $trophy->detail,
            'progress_target_value' => $trophy->progressTarget,
            'reward_name' => $trophy->rewardName,
        ];
        $hasChanged = $groupHasChanged || CatalogUpdate::findChanges($row, $stored) !== [];
        $description = sprintf('"%s" (%s/%d)', $trophy->name, $groupPath, $trophy->id);

        $row['icon_url'] = $this->pictures->resolve(
            PsnImageType::Trophy,
            $trophy->iconUrl,
            'trophy icon for ' . $description,
            self::filename($stored, 'icon_url'),
            $hasChanged
        );
        $row['reward_image_url'] = $trophy->rewardImageUrl === null
            ? null
            : $this->pictures->resolve(
                PsnImageType::Reward,
                $trophy->rewardImageUrl,
                'reward image for ' . $description,
                self::filename($stored, 'reward_image_url'),
                $hasChanged
            );

        return $row;
    }

    /**
     * Sony doesn't tell that a game is for PlayStation VR. A person has added that, and has taken away the
     * console when the game can't be played without the headset.
     *
     * @param list<string> $platforms
     */
    private static function mergePlatforms(array $platforms, string $stored): string
    {
        $stored = CommaSeparatedValues::parseUppercaseTrimmed($stored);

        foreach ([[Platform::PsVr2, Platform::Ps5], [Platform::PsVr, Platform::Ps4]] as [$headset, $console]) {
            if (in_array($headset->label(), $stored, true)) {
                $platforms = array_diff(
                    $platforms,
                    [$headset->label()],
                    in_array($console->label(), $stored, true) ? [] : [$console->label()]
                );
                $platforms[] = $headset->label();
            }
        }

        return implode(',', $platforms);
    }

    /**
     * @param array<string, int|string|null>|null $stored
     */
    private static function filename(?array $stored, string $column): ?string
    {
        return isset($stored[$column]) ? (string) $stored[$column] : null;
    }
}
