<?php

declare(strict_types=1);

namespace PSN100\Catalog;

use PSN100\Image\PsnImageType;

/**
 * What has to be saved to bring the catalog up to date with a title: every value that is new or different.
 */
final readonly class CatalogUpdate
{
    /** The columns of a title and of a trophy that its history keeps. It keeps all of a group. */
    private const array TITLE_HISTORY = ['detail' => true, 'icon_url' => true, 'set_version' => true];

    private const array TROPHY_HISTORY = [
        'group_id' => true,
        'name' => true,
        'detail' => true,
        'icon_url' => true,
        'progress_target_value' => true,
    ];

    private const array FIELD_LABELS = [
        'name' => 'Name',
        'detail' => 'Detail',
        'icon_url' => 'Icon',
        'platform' => 'Platforms',
        'set_version' => 'Set Version',
        'group_id' => 'Group',
        'hidden' => 'Hidden',
        'type' => 'Type',
        'progress_target_value' => 'Progress Target',
        'reward_name' => 'Reward Name',
        'reward_image_url' => 'Reward Image',
    ];

    /** @var array<string, int|string|null> The changed columns of the title, or all of them when it is new. */
    public array $title;

    /** @var array<array-key, array<string, int|string|null>> The same for its groups, by group id. */
    public array $groups;

    /** @var array<int, array<string, int|string|null>> The same for its trophies, by order id. */
    public array $trophies;

    /** False when the title has a placeholder for a picture that could not be downloaded, after the update. */
    public bool $hasAllPictures;

    /**
     * @param array<string, int|string|null> $title what the catalog should have
     * @param array<array-key, array<string, int|string|null>> $groups by group id
     * @param array<int, array<string, int|string|null>> $trophies by order id
     */
    public function __construct(public StoredTitle $stored, array $title, array $groups, array $trophies)
    {
        $this->title = self::findChanges($title, $stored->title);
        $this->groups = self::findChangedRows($groups, $stored->groups);
        $this->trophies = self::findChangedRows($trophies, $stored->trophies);

        $rows = [
            $title,
            ...array_values(array_replace($stored->groups, $groups)),
            ...array_values(array_replace($stored->trophies, $trophies)),
        ];
        $this->hasAllPictures = !in_array(
            PsnImageType::NO_FILE,
            [...array_column($rows, 'icon_url'), ...array_column($rows, 'reward_image_url')],
            true
        );
    }

    /**
     * An empty value and none are the same thing.
     *
     * @param array<string, int|string|null> $row
     * @param array<string, int|string|null>|null $stored
     * @return array<string, int|string|null>
     */
    #[\NoDiscard]
    public static function findChanges(array $row, ?array $stored): array
    {
        return array_diff_assoc($row, $stored ?? []);
    }

    public function isEmpty(): bool
    {
        return $this->title === [] && $this->groups === [] && $this->trophies === [];
    }

    public function isNewTitle(): bool
    {
        return $this->stored->title === null;
    }

    public function isNewTrophy(int $orderId): bool
    {
        return isset($this->trophies[$orderId]) && !isset($this->stored->trophies[$orderId]);
    }

    /**
     * @return list<int> The ids of the trophies that are of another type now, so that their players get new totals.
     */
    public function findTrophyIdsOfAnotherType(): array
    {
        $changes = array_filter($this->trophies, static fn (array $changes): bool => isset($changes['type']));

        return array_map(intval(...), array_column(array_intersect_key($this->stored->trophies, $changes), 'id'));
    }

    /**
     * Whether the title's history would show a difference.
     */
    public function changesHistory(): bool
    {
        return array_intersect_key($this->title, self::TITLE_HISTORY) !== []
            || $this->groups !== []
            || array_any(
                $this->trophies,
                static fn (array $changes): bool => array_intersect_key($changes, self::TROPHY_HISTORY) !== []
            );
    }

    /**
     * @return list<CatalogChange>
     */
    public function describe(): array
    {
        $changes = self::describeRow('Trophy Title', $this->title, $this->stored->title);

        foreach ($this->groups as $groupId => $group) {
            array_push($changes, ...self::describeRow(
                sprintf('Group "%s" (%s)', $this->groupName($groupId), $groupId),
                $group,
                $this->stored->groups[$groupId] ?? null
            ));
        }

        foreach ($this->trophies as $orderId => $trophy) {
            array_push($changes, ...self::describeRow(
                $this->describeTrophy($orderId),
                $trophy,
                $this->stored->trophies[$orderId] ?? null
            ));
        }

        return $changes;
    }

    /**
     * Which trophy it is, for a person to read.
     */
    public function describeTrophy(int $orderId): string
    {
        $trophy = [...$this->stored->trophies[$orderId] ?? [], ...$this->trophies[$orderId] ?? []];
        $groupId = (string) $trophy['group_id'];

        return sprintf(
            'Trophy "%s" (#%d) in group "%s" (%s)',
            $trophy['name'],
            $orderId,
            $this->groupName($groupId),
            $groupId
        );
    }

    private function groupName(int|string $groupId): string
    {
        return (string) ($this->groups[$groupId]['name'] ?? $this->stored->groups[$groupId]['name'] ?? '');
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, array<string, int|string|null>> $rows
     * @param array<array-key, array<string, int|string|null>> $stored
     * @return array<TKey, array<string, int|string|null>>
     */
    private static function findChangedRows(array $rows, array $stored): array
    {
        $changes = [];

        foreach ($rows as $key => $row) {
            $changes[$key] = self::findChanges($row, $stored[$key] ?? null);
        }

        return array_filter($changes);
    }

    /**
     * @param array<string, int|string|null> $changes
     * @param array<string, int|string|null>|null $stored
     * @return list<CatalogChange>
     */
    private static function describeRow(string $context, array $changes, ?array $stored): array
    {
        $descriptions = [];

        foreach ($changes as $column => $value) {
            $previous = self::describeValue($stored[$column] ?? null);
            $current = self::describeValue($value);

            // Empty columns of something new are not worth mentioning.
            if ($previous !== $current) {
                $descriptions[] = new CatalogChange($context, self::FIELD_LABELS[$column], $previous, $current);
            }
        }

        return $descriptions;
    }

    private static function describeValue(int|string|null $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
