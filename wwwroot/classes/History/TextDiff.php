<?php

declare(strict_types=1);

namespace PSN100\History;

use PSN100\Html;

/**
 * Marks the words that differ between two versions of a text.
 */
final readonly class TextDiff
{
    private const string WORD = '/\S+/u';

    /**
     * @return array{string, string} the HTML of the previous and the current text
     */
    #[\NoDiscard]
    public static function render(string $previous, string $current): array
    {
        $unchanged = self::findUnchangedWords(self::splitWords($previous), self::splitWords($current));

        return [
            self::markWords($previous, $unchanged, 'removed'),
            self::markWords($current, array_flip($unchanged), 'added'),
        ];
    }

    /**
     * @return list<string>
     */
    private static function splitWords(string $text): array
    {
        preg_match_all(self::WORD, $text, $matches);

        return $matches[0];
    }

    /**
     * Finds the longest common subsequence of the words.
     *
     * @param list<string> $previous
     * @param list<string> $current
     * @return array<int, int> where each word that is left is in the current text, by where it was in the previous
     */
    private static function findUnchangedWords(array $previous, array $current): array
    {
        // How many words the rest of the texts have in common, from a word of each.
        $common = array_fill(0, count($previous) + 1, array_fill(0, count($current) + 1, 0));

        for ($i = count($previous) - 1; $i >= 0; $i--) {
            for ($j = count($current) - 1; $j >= 0; $j--) {
                $common[$i][$j] = $previous[$i] === $current[$j]
                    ? $common[$i + 1][$j + 1] + 1
                    : max($common[$i + 1][$j], $common[$i][$j + 1]);
            }
        }

        $unchanged = [];
        $i = $j = 0;

        while (isset($previous[$i], $current[$j])) {
            if ($previous[$i] === $current[$j]) {
                $unchanged[$i++] = $j++;
            } elseif ($common[$i + 1][$j] >= $common[$i][$j + 1]) {
                $i++;
            } else {
                $j++;
            }
        }

        return $unchanged;
    }

    /**
     * @param array<int, int> $unchanged by where the word is in the text
     */
    private static function markWords(string $text, array $unchanged, string $change): string
    {
        $number = 0;
        $html = preg_replace_callback(
            self::WORD,
            static function (array $match) use (&$number, $unchanged, $change): string {
                $word = Html::escape($match[0]);

                return isset($unchanged[$number++])
                    ? $word
                    : "<mark class=\"history-highlight history-highlight--{$change}\">{$word}</mark>";
            },
            $text
        );

        // Words beside each other share a mark.
        return (string) preg_replace('/<\/mark>(\s+)<mark[^>]*>/u', '$1', (string) $html);
    }
}
