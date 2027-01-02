<?php

declare(strict_types=1);

namespace PSN100\History;

use PSN100\Game\GameDetails;
use PSN100\Html;
use PSN100\Image\PsnImageType;
use PSN100\Image\Thumbnail;

/**
 * Shows the values of a game's history, and how they have changed.
 */
final readonly class HistoryRenderer
{
    private const string NOTHING = '<span class="history-diff__empty">&mdash;</span>';

    public function __construct(private GameDetails $game)
    {
    }

    /**
     * A text or number in a table, where the whole row is marked when it is new.
     */
    #[\NoDiscard]
    public function renderText(HistoryValue $value): string
    {
        return $value->isNew || !$value->isChanged()
            ? self::formatText($value->current)
            : $this->renderTextChange($value);
    }

    /**
     * A picture in a table, where the whole row is marked when it is new.
     */
    #[\NoDiscard]
    public function renderIcon(HistoryValue $value, PsnImageType $type, string $name): string
    {
        return $value->isNew || !$value->isChanged()
            ? $this->formatIcon($value->current, $type, $name)
            : $this->renderIconChange($value, $type, $name);
    }

    #[\NoDiscard]
    public function renderTextChange(HistoryValue $value): string
    {
        [$previous, $current] = is_string($value->previous) && is_string($value->current)
            ? array_map(nl2br(...), TextDiff::render($value->previous, $value->current))
            : [self::formatText($value->previous), self::formatText($value->current)];

        return self::renderBoxes($value->isNew ? null : $previous, $current);
    }

    #[\NoDiscard]
    public function renderIconChange(HistoryValue $value, PsnImageType $type, string $name): string
    {
        return self::renderBoxes(
            $value->isNew ? null : $this->formatIcon($value->previous, $type, $name),
            $this->formatIcon($value->current, $type, $name)
        );
    }

    private static function renderBoxes(?string $previousHtml, string $currentHtml): string
    {
        return '<div class="history-diff">'
            . ($previousHtml === null ? '' : '<div class="history-diff__previous">'
                . "<span class=\"visually-hidden\">Previous value:</span>{$previousHtml}</div>")
            . '<div class="history-diff__current">'
            . "<span class=\"visually-hidden\">New value:</span>{$currentHtml}</div>"
            . '</div>';
    }

    private static function formatText(string|int|null $value): string
    {
        return $value === null ? self::NOTHING : nl2br(Html::escape((string) $value));
    }

    private function formatIcon(string|int|null $fileName, PsnImageType $type, string $name): string
    {
        return $fileName === null ? self::NOTHING : sprintf(
            '<img class="rounded" style="height: %s;" src="%s" loading="lazy" alt="%s">',
            $type === PsnImageType::Title ? '5.5rem' : '3.5rem',
            Html::escape(Thumbnail::getPath($type->getPath((string) $fileName, $this->game->platform))),
            Html::escape($name)
        );
    }
}
