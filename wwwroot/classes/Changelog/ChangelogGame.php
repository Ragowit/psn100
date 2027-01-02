<?php

declare(strict_types=1);

namespace PSN100\Changelog;

use PSN100\CommaSeparatedValues;
use PSN100\Html;
use PSN100\RouteName;
use PSN100\Slug;

/**
 * A game in the changelog, as HTML.
 */
final readonly class ChangelogGame
{
    /**
     * @param ?string $name null when the game has been deleted
     */
    public function __construct(
        private int $id,
        private ?string $name,
        private string $platforms = '',
        private string $region = '',
    ) {
    }

    /**
     * A link to the game, and its platforms.
     */
    #[\NoDiscard]
    public function render(): string
    {
        return $this->renderLink() . $this->renderPlatforms();
    }

    /**
     * The region tells the versions of a game apart.
     */
    #[\NoDiscard]
    public function renderWithRegion(): string
    {
        $region = $this->region === '' ? '' : ' ' . self::renderBadge($this->region);

        return $this->renderLink() . $region . $this->renderPlatforms();
    }

    private function renderLink(): string
    {
        return $this->name === null
            ? 'a game that has been deleted'
            : sprintf(
                '<a href="%s">%s</a>',
                Html::escape(RouteName::Game->getPath(Slug::create($this->id, $this->name))),
                Html::escape($this->name)
            );
    }

    private function renderPlatforms(): string
    {
        $platforms = CommaSeparatedValues::parseTrimmed($this->platforms);

        return $platforms === [] ? '' : ' (' . implode(' ', array_map(self::renderBadge(...), $platforms)) . ')';
    }

    private static function renderBadge(string $text): string
    {
        return '<span class="badge rounded-pill text-bg-primary">' . Html::escape($text) . '</span>';
    }
}
