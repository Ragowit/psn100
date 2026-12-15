<?php

declare(strict_types=1);

use PSN100\ChangelogEntryType;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/TestCase.php';

final class TrophyMetaStatusTest extends TestCase
{
    public function testFromValueFallsBackToObtainable(): void
    {
        $this->assertSame(TrophyMetaStatus::Obtainable, TrophyMetaStatus::fromValue(0));
        $this->assertSame(TrophyMetaStatus::Unobtainable, TrophyMetaStatus::fromValue(1));
        $this->assertSame(TrophyMetaStatus::Obtainable, TrophyMetaStatus::fromValue(99));
    }

    public function testFromMixedAcceptsEnumAndScalars(): void
    {
        $this->assertSame(
            TrophyMetaStatus::Unobtainable,
            TrophyMetaStatus::fromMixed(TrophyMetaStatus::Unobtainable)
        );
        $this->assertSame(TrophyMetaStatus::Unobtainable, TrophyMetaStatus::fromMixed('1'));
        $this->assertSame(TrophyMetaStatus::Obtainable, TrophyMetaStatus::fromMixed(null));
    }

    public function testLabelAndChangeType(): void
    {
        $this->assertSame('unobtainable', TrophyMetaStatus::Unobtainable->label());
        $this->assertSame('obtainable', TrophyMetaStatus::Obtainable->label());
        $this->assertSame(
            ChangelogEntryType::GAME_UNOBTAINABLE,
            TrophyMetaStatus::Unobtainable->changeType()
        );
        $this->assertSame(
            ChangelogEntryType::GAME_OBTAINABLE,
            TrophyMetaStatus::Obtainable->changeType()
        );
    }
}
