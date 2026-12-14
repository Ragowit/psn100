<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';

final class ReplacedTitlesIndexTest extends TestCase
{
    public function testQueryAndSchemaUseMultiValuedObsoleteTitleIndex(): void
    {
        $service = file_get_contents(__DIR__ . '/../wwwroot/classes/GameHeaderService.php');
        $schema = file_get_contents(__DIR__ . '/../database/psn100.sql');

        $this->assertStringContainsString('MEMBER OF (ttm.obsolete_ids_json)', $service);
        $this->assertStringContainsString('`obsolete_ids_json` json GENERATED ALWAYS AS', $schema);
        // SQL keywords are case-insensitive and schema exports differ in casing.
        $this->assertStringContainsString(
            '`idx_ttm_obsolete_ids` ((cast(`obsolete_ids_json` as unsigned array)))',
            strtolower($schema)
        );
    }
}
