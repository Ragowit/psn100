<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Maps PSN trophy list platforms to IGDB platform ids.
 */
final class IgdbPlatform
{
    /**
     * IGDB platform ids per platform label, most specific first. VR lists fall
     * back to the console they run on, since IGDB often only has that date.
     */
    private const array IDS_BY_LABEL = [
        'PS3' => [9],
        'PSVITA' => [46],
        'PS4' => [48],
        'PSVR' => [165, 48],
        'PS5' => [167],
        'PSVR2' => [390, 167],
        'PC' => [6],
    ];

    /**
     * @return list<int>
     */
    #[\NoDiscard]
    public static function idsForLabel(string $label): array
    {
        return self::IDS_BY_LABEL[strtoupper(trim($label))] ?? [];
    }
}
