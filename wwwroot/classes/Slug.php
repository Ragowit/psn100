<?php

declare(strict_types=1);

namespace PSN100;

/**
 * How an address names a game or a trophy, such as "123-game-name". Only the id is read back.
 */
final class Slug
{
    private const string TRANSLITERATOR_RULES = ':: Any-Latin;'
        . ':: NFD;'
        . ':: [:Nonspacing Mark:] Remove;'
        . ':: NFC;'
        . ':: [:Punctuation:] Remove;'
        . ':: Lower();'
        . '[:Separator:] > \'-\'';

    private static ?\Transliterator $transliterator = null;

    #[\NoDiscard]
    public static function create(int|string $id, string $name): string
    {
        return rtrim($id . '-' . self::slugify($name), '-');
    }

    private static function slugify(string $name): string
    {
        $text = $name
            |> (fn(string $value): string => preg_replace('/\s+/', ' ', $value) ?? $value)
            |> trim(...)
            |> (fn(string $value): string => str_replace(['&', '%', ' - '], ['and', 'percent', ' '], $value));

        $slug = self::getTransliterator()->transliterate($text);
        if (!is_string($slug) || $slug === '') {
            $slug = $text;
        }

        // Always collapse to ASCII URL-safe characters. ICU leaves symbols such as
        // "×" (U+00D7) in place after punctuation removal, and those break routing
        // when Apache exposes a decoded SCRIPT_URL to PHP.
        return $slug
            |> strtolower(...)
            |> (fn(string $value): string => preg_replace('/[^a-z0-9]+/', '-', $value) ?? $value)
            |> (fn(string $value): string => trim($value, '-'));
    }

    private static function getTransliterator(): \Transliterator
    {
        return self::$transliterator
            ??= \Transliterator::createFromRules(self::TRANSLITERATOR_RULES)
                ?? throw new \RuntimeException('Unable to create slug transliterator.');
    }
}
