<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbLanguageSupport;
use PSN100\Igdb\IgdbRelation;

require_once __DIR__ . '/TestCase.php';

final class IgdbLanguageSupportTest extends TestCase
{
    public function testMapsSupportTypesToRelations(): void
    {
        $relations = IgdbLanguageSupport::relations(['language_supports' => [
            ['language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => ['name' => 'Audio']],
            ['language' => ['id' => 9, 'name' => ' French '], 'language_support_type' => ['name' => 'subtitles']],
            ['language' => ['id' => 12, 'name' => 'Japanese'], 'language_support_type' => ['name' => 'Interface']],
        ]]);

        $this->assertSame(
            [
                [IgdbRelation::AudioLanguage, 7, 'English'],
                [IgdbRelation::SubtitleLanguage, 9, 'French'],
                [IgdbRelation::InterfaceLanguage, 12, 'Japanese'],
            ],
            array_map(static fn($item): array => [$item->relation, $item->entityId, $item->entityName], $relations)
        );
    }

    public function testSkipsUnknownTypesAndMalformedRows(): void
    {
        $relations = IgdbLanguageSupport::relations(['language_supports' => [
            'not an array',
            ['language' => 7, 'language_support_type' => ['name' => 'Audio']],
            ['language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => 1],
            ['language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => ['name' => 'Sign language']],
            ['language' => ['id' => 0, 'name' => 'English'], 'language_support_type' => ['name' => 'Audio']],
            ['language' => ['id' => 7, 'name' => ' '], 'language_support_type' => ['name' => 'Audio']],
        ]]);

        $this->assertSame([], $relations);
        $this->assertSame([], IgdbLanguageSupport::relations(['language_supports' => 'x']));
        $this->assertSame([], IgdbLanguageSupport::relations([]));
    }
}
