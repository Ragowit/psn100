<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;

require_once __DIR__ . '/CommaSeparatedValues.php';
require_once __DIR__ . '/GameAvailabilityStatus.php';
require_once __DIR__ . '/GameStatusBadge.php';
require_once __DIR__ . '/HistoryDiffTokenState.php';
require_once __DIR__ . '/HistoryIconType.php';
require_once __DIR__ . '/HistoryIconState.php';
require_once __DIR__ . '/Html.php';
require_once __DIR__ . '/Platform.php';

/**
 * Utility responsible for rendering the visual diff blocks that appear on the
 * game history page.  The renderer keeps all of the formatting logic inside a
 * dedicated class instead of relying on a collection of global helper
 * functions, which makes the behaviour easier to test and reuse.
 */
final readonly class GameHistoryRenderer
{
    /**
     * @param array{previous: mixed, current: mixed}|null $diff
     */
    #[\NoDiscard]
    public function renderTextDiff(?array $diff, bool $isMultiline = false, bool $hidePrevious = false): string
    {
        if ($diff === null) {
            return '';
        }

        $previousValue = is_string($diff['previous'] ?? null) ? $diff['previous'] : null;
        $currentValue = is_string($diff['current'] ?? null) ? $diff['current'] : null;

        if ($previousValue !== null && $currentValue !== null) {
            $highlighted = $this->highlightTextDiff($previousValue, $currentValue, $isMultiline);
            $previous = $highlighted['previous'];
            $current = $highlighted['current'];
        } else {
            $previous = $this->formatText($previousValue, $isMultiline);
            $current = $this->formatText($currentValue, $isMultiline);
        }

        return $this->renderDiffBlocks($previous, $current, $hidePrevious);
    }

    /**
     * @param array{previous: mixed, current: mixed}|null $diff
     */
    #[\NoDiscard]
    public function renderNumberDiff(?array $diff, bool $hidePrevious = false): string
    {
        if ($diff === null) {
            return '';
        }

        $previous = $this->formatNumber(isset($diff['previous']) && is_int($diff['previous']) ? $diff['previous'] : null);
        $current = $this->formatNumber(isset($diff['current']) && is_int($diff['current']) ? $diff['current'] : null);

        return $this->renderDiffBlocks($previous, $current, $hidePrevious);
    }

    #[\NoDiscard]
    public function renderSingleText(?string $value, bool $isMultiline = false): string
    {
        return $this->formatText($value, $isMultiline);
    }

    #[\NoDiscard]
    public function renderSingleNumber(?int $value): string
    {
        return $this->formatNumber($value);
    }

    /**
     * @param array{previous: mixed, current: mixed}|null $diff
     */
    #[\NoDiscard]
    public function renderIconDiff(
        ?array $diff,
        GameDetails $game,
        HistoryIconType $type,
        ?string $name,
        bool $hidePrevious = false
    ): string {
        if ($diff === null) {
            return '';
        }

        $previous = $this->formatIcon(
            is_string($diff['previous'] ?? null) ? $diff['previous'] : null,
            $game,
            $type,
            $name,
            HistoryIconState::Previous
        );
        $current = $this->formatIcon(
            is_string($diff['current'] ?? null) ? $diff['current'] : null,
            $game,
            $type,
            $name,
            HistoryIconState::Current
        );

        return $this->renderDiffBlocks($previous, $current, $hidePrevious);
    }

    #[\NoDiscard]
    public function renderSingleIcon(?string $iconUrl, GameDetails $game, HistoryIconType $type, ?string $name): string
    {
        $resolvedPath = $this->resolveIconPath($iconUrl, $game, $type);

        if ($resolvedPath === null) {
            return '<div class="text-center"><span class="history-diff__empty">&mdash;</span></div>';
        }

        ['objectFit' => $objectFit, 'directory' => $directory, 'height' => $height] = $type->display();

        return '<div class="text-center">'
            . '<img class="' . $objectFit . ' rounded" style="height: ' . $height . 'rem;" src="/img/' . $directory . '/'
            . Html::escape($resolvedPath) . '" alt="' . Html::escape($name ?? '') . '">'
            . '</div>';
    }

    private function renderDiffBlocks(string $previousHtml, string $currentHtml, bool $hidePrevious = false): string
    {
        $html = '<div class="history-diff">';

        if (!$hidePrevious) {
            $html .= '<div class="history-diff__previous"><span class="visually-hidden">Previous value:</span>'
                . $previousHtml . '</div>';
        }

        $html .= '<div class="history-diff__current"><span class="visually-hidden">New value:</span>'
            . $currentHtml . '</div>';
        $html .= '</div>';

        return $html;
    }

    private function formatText(?string $value, bool $isMultiline = false): string
    {
        if ($value === null || $value === '') {
            return '<span class="history-diff__empty">&mdash;</span>';
        }

        $escaped = $value |> Html::escape(...);

        return $isMultiline ? ($escaped |> nl2br(...)) : $escaped;
    }

    private function formatNumber(?int $value): string
    {
        if ($value === null) {
            return '<span class="history-diff__empty">&mdash;</span>';
        }

        return Html::escape((string) $value);
    }

    /**
     * @return array{previous: string, current: string}
     */
    private function highlightTextDiff(string $previousValue, string $currentValue, bool $isMultiline): array
    {
        $previousTokens = $this->tokenizeString($previousValue);
        $currentTokens = $this->tokenizeString($currentValue);
        $diff = $this->buildTokenDiff($previousTokens, $currentTokens);

        return [
            'previous' => $this->renderHighlightedTokens($diff['previous'], $isMultiline),
            'current' => $this->renderHighlightedTokens($diff['current'], $isMultiline),
        ];
    }

    /**
     * @return list<string>
     */
    private function tokenizeString(string $value): array
    {
        $tokens = preg_split('/(\s+)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        if ($tokens === false) {
            return [$value];
        }

        return $tokens;
    }

    /**
     * @param list<string> $previousTokens
     * @param list<string> $currentTokens
     * @return array{previous: list<array{value: string, state: HistoryDiffTokenState}>, current: list<array{value: string, state: HistoryDiffTokenState}>}
     */
    private function buildTokenDiff(array $previousTokens, array $currentTokens): array
    {
        $previousLength = count($previousTokens);
        $currentLength = count($currentTokens);

        $lcs = array_fill(0, $previousLength + 1, array_fill(0, $currentLength + 1, 0));

        for ($i = $previousLength - 1; $i >= 0; $i--) {
            for ($j = $currentLength - 1; $j >= 0; $j--) {
                if ($previousTokens[$i] === $currentTokens[$j]) {
                    $lcs[$i][$j] = $lcs[$i + 1][$j + 1] + 1;
                } else {
                    $lcs[$i][$j] = max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
                }
            }
        }

        $previousDiff = [];
        $currentDiff = [];
        $i = 0;
        $j = 0;

        while ($i < $previousLength && $j < $currentLength) {
            if ($previousTokens[$i] === $currentTokens[$j]) {
                $previousDiff[] = ['value' => $previousTokens[$i], 'state' => HistoryDiffTokenState::Equal];
                $currentDiff[] = ['value' => $currentTokens[$j], 'state' => HistoryDiffTokenState::Equal];
                $i++;
                $j++;
                continue;
            }

            if ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $previousDiff[] = ['value' => $previousTokens[$i], 'state' => HistoryDiffTokenState::Removed];
                $i++;
                continue;
            }

            $currentDiff[] = ['value' => $currentTokens[$j], 'state' => HistoryDiffTokenState::Added];
            $j++;
        }

        while ($i < $previousLength) {
            $previousDiff[] = ['value' => $previousTokens[$i], 'state' => HistoryDiffTokenState::Removed];
            $i++;
        }

        while ($j < $currentLength) {
            $currentDiff[] = ['value' => $currentTokens[$j], 'state' => HistoryDiffTokenState::Added];
            $j++;
        }

        return ['previous' => $previousDiff, 'current' => $currentDiff];
    }

    /**
     * @param list<array{value: string, state: HistoryDiffTokenState}> $tokens
     */
    private function renderHighlightedTokens(array $tokens, bool $isMultiline): string
    {
        $html = '';
        $highlightTokens = [];
        $highlightState = null;

        $flushHighlight = function () use (&$highlightTokens, &$html, &$highlightState): void {
            if ($highlightState === null) {
                return;
            }

            $isNonWhitespace = static fn (array $token): bool => !$token['isWhitespace'];
            $firstNonWhitespaceIndex = array_find_key($highlightTokens, $isNonWhitespace);
            $lastNonWhitespaceIndex = array_find_key(array_reverse($highlightTokens, true), $isNonWhitespace);

            if ($firstNonWhitespaceIndex === null || $lastNonWhitespaceIndex === null) {
                foreach ($highlightTokens as $token) {
                    $html .= $token['value'];
                }
                $highlightTokens = [];
                $highlightState = null;

                return;
            }

            for ($i = 0; $i < $firstNonWhitespaceIndex; $i++) {
                $html .= $highlightTokens[$i]['value'];
            }

            $html .= '<mark class="history-highlight history-highlight--' . $highlightState->value . '">';
            for ($i = $firstNonWhitespaceIndex; $i <= $lastNonWhitespaceIndex; $i++) {
                $html .= $highlightTokens[$i]['value'];
            }
            $html .= '</mark>';

            for ($i = $lastNonWhitespaceIndex + 1, $count = count($highlightTokens); $i < $count; $i++) {
                $html .= $highlightTokens[$i]['value'];
            }

            $highlightTokens = [];
            $highlightState = null;
        };

        foreach ($tokens as $token) {
            $isWhitespace = trim($token['value']) === '';
            $escaped = Html::escape($token['value']);

            if ($isWhitespace && $isMultiline) {
                $escaped = str_replace(["\r\n", "\n", "\r"], '<br>', $escaped);
            }

            if (!$token['state']->isEqual()) {
                if ($highlightState !== $token['state']) {
                    $flushHighlight();
                }

                $highlightState = $token['state'];
                $highlightTokens[] = ['value' => $escaped, 'isWhitespace' => $isWhitespace];
                continue;
            }

            if ($highlightState !== null && $isWhitespace) {
                $highlightTokens[] = ['value' => $escaped, 'isWhitespace' => true];
                continue;
            }

            $flushHighlight();
            $html .= $escaped;
        }

        $flushHighlight();

        return $html;
    }

    private function resolveIconPath(?string $iconUrl, GameDetails $game, HistoryIconType $type): ?string
    {
        if ($iconUrl === null || $iconUrl === '') {
            return null;
        }

        if ($iconUrl === '.png') {
            $hasPs5Assets = Platform::usesPlayStation5Assets($game->getPlatform());

            if ($type->usesGameMissingAsset()) {
                return $hasPs5Assets ? '../missing-ps5-game-and-trophy.png' : '../missing-ps4-game.png';
            }

            return $hasPs5Assets ? '../missing-ps5-game-and-trophy.png' : '../missing-ps4-trophy.png';
        }

        return $iconUrl;
    }

    private function formatIcon(
        ?string $iconUrl,
        GameDetails $game,
        HistoryIconType $type,
        ?string $name,
        HistoryIconState $state
    ): string {
        $resolvedPath = $this->resolveIconPath($iconUrl, $game, $type);

        if ($resolvedPath === null) {
            return '<div class="text-center"><span class="history-diff__empty">&mdash;</span></div>';
        }

        $borderClass = $state->borderClass();
        ['objectFit' => $objectFit, 'directory' => $directory, 'height' => $height] = $type->display();

        return '<div class="text-center">'
            . '<img class="' . $objectFit . ' border border-2 ' . $borderClass . ' rounded" style="height: ' . $height . 'rem;" src="/img/'
            . $directory . '/' . Html::escape($resolvedPath)
            . '" alt="' . Html::escape($name ?? '') . '">'
            . '</div>';
    }
}
