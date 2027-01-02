<?php

declare(strict_types=1);

namespace PSN100\Changelog;

use DateTimeImmutable;
use PSN100\ChangelogEntryType;
use PSN100\Html;

/**
 * Something that has been done with a game.
 */
final readonly class ChangelogEntry
{
    /**
     * What fromRow() reads: the change c, its game tt1 with ttm1, and the other game tt2.
     */
    public const string COLUMNS = 'c.time, c.change_type, c.param_1, c.param_2, c.extra, tt1.name AS param_1_name, '
        . 'tt1.platform AS param_1_platform, ttm1.region AS param_1_region, tt2.name AS param_2_name, '
        . 'tt2.platform AS param_2_platform';

    /**
     * @param ?ChangelogGame $otherGame the merged game, when something has been done with one of its versions
     * @param string $extra the name of a game that has been deleted
     */
    public function __construct(
        public DateTimeImmutable $time,
        public ChangelogEntryType $type,
        private ChangelogGame $game,
        private ?ChangelogGame $otherGame = null,
        private string $extra = '',
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        $text = static fn (string $column): string => (string) ($row[$column] ?? '');
        $name = static fn (string $column): ?string => isset($row[$column]) ? (string) $row[$column] : null;

        return new self(
            new DateTimeImmutable((string) $row['time']),
            ChangelogEntryType::from((string) $row['change_type']),
            new ChangelogGame(
                (int) $row['param_1'],
                $name('param_1_name'),
                $text('param_1_platform'),
                $text('param_1_region')
            ),
            $row['param_2'] === null
                ? null
                : new ChangelogGame((int) $row['param_2'], $name('param_2_name'), $text('param_2_platform')),
            $text('extra'),
        );
    }

    /**
     * What has been done, as HTML.
     */
    #[\NoDiscard]
    public function render(): string
    {
        $game = $this->game->render();
        $version = $this->game->renderWithRegion();
        $mergedGame = $this->otherGame?->render() ?? '';

        return match ($this->type) {
            ChangelogEntryType::GAME_CLONE => "{$game} was cloned: {$mergedGame}",
            ChangelogEntryType::GAME_COPY => "Copied trophy data from {$version} into {$mergedGame}.",
            ChangelogEntryType::GAME_DELETE => sprintf(
                "The merged game entry for '%s' has been deleted.",
                Html::escape($this->extra)
            ),
            ChangelogEntryType::GAME_DELISTED => "{$game} status was set to delisted.",
            ChangelogEntryType::GAME_DELISTED_AND_OBSOLETE => "{$game} status was set to delisted &amp; obsolete.",
            ChangelogEntryType::GAME_HISTORY_SNAPSHOT => "A new trophy history snapshot was recorded for {$version}.",
            ChangelogEntryType::GAME_MERGE => "{$version} was merged into {$mergedGame}",
            ChangelogEntryType::GAME_NORMAL => "{$game} status was set to normal.",
            ChangelogEntryType::GAME_OBSOLETE => "{$game} status was set to obsolete.",
            ChangelogEntryType::GAME_OBTAINABLE => "Trophies have been tagged as obtainable for {$version}.",
            ChangelogEntryType::GAME_RESCAN => "{$version} was rescanned.",
            ChangelogEntryType::GAME_RESET => $this->otherGame === null
                ? "Merged trophies have been reset for {$game}."
                : "{$version} is no longer merged into {$mergedGame}",
            ChangelogEntryType::GAME_UNOBTAINABLE => "Trophies have been tagged as unobtainable for {$version}.",
            ChangelogEntryType::GAME_UPDATE => "{$version} was updated.",
            ChangelogEntryType::GAME_VERSION => "{$version} has a new version.",
        };
    }
}
