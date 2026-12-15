<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use PSN100\Image\PsnImageType;

/**
 * A database column that stores an image filename, with the primary key needed to
 * back it up and restore it, and the leading key column used to update it in chunks.
 */
final readonly class ImageReferenceColumn
{
    /**
     * @param list<string> $primaryKey
     */
    public function __construct(
        final public PsnImageType $type,
        final public string $table,
        final public string $column,
        final public array $primaryKey,
        final public bool $isHistory,
    ) {
    }

    public function chunkColumn(): string
    {
        return $this->primaryKey[0];
    }

    public function backupTable(): string
    {
        return sprintf('psn100_image_migration_bak_%s_%s', $this->table, $this->column);
    }

    /**
     * Every column in the schema that references cached PSN artwork.
     *
     * @return list<self>
     */
    public static function all(): array
    {
        return [
            new self(PsnImageType::Title, 'trophy_title', 'icon_url', ['id'], false),
            new self(PsnImageType::Title, 'trophy_title_history', 'icon_url', ['id'], true),
            new self(PsnImageType::Group, 'trophy_group', 'icon_url', ['id'], false),
            new self(PsnImageType::Group, 'trophy_group_history', 'icon_url', ['title_history_id', 'group_id'], true),
            new self(PsnImageType::Trophy, 'trophy', 'icon_url', ['id'], false),
            new self(
                PsnImageType::Trophy,
                'trophy_history',
                'icon_url',
                ['title_history_id', 'group_id', 'order_id'],
                true
            ),
            new self(PsnImageType::Reward, 'trophy', 'reward_image_url', ['id'], false),
        ];
    }

    /**
     * @return list<self>
     */
    public static function forType(PsnImageType $type): array
    {
        return array_values(array_filter(self::all(), static fn (self $column): bool => $column->type === $type));
    }
}
