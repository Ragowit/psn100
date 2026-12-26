<?php

declare(strict_types=1);

use PSN100\PlayerOptOutMarker;

require_once __DIR__ . '/TestCase.php';

final class PlayerOptOutMarkerTest extends TestCase
{
    public function testFindsOptOutAnywhereRegardlessOfCaseAndSpacing(): void
    {
        $texts = [
            'PSN100 OPTOUT',
            'psn100 optout',
            "Hello!\nTrophy hunter. Psn100 OptOut, thanks",
            'PSN 100 OPT-OUT',
            'PSN100: opt out',
            '★PSN100 OPTOUT★',
        ];

        foreach ($texts as $text) {
            $this->assertSame(PlayerOptOutMarker::OptOut, PlayerOptOutMarker::fromAboutMe($text), $text);
        }
    }

    public function testFindsOptIn(): void
    {
        $this->assertSame(PlayerOptOutMarker::OptIn, PlayerOptOutMarker::fromAboutMe('hi psn100 optin'));
    }

    public function testOptOutWinsWhenBothArePresent(): void
    {
        $this->assertSame(
            PlayerOptOutMarker::OptOut,
            PlayerOptOutMarker::fromAboutMe('PSN100 OPTOUT PSN100 OPTIN')
        );
        $this->assertSame(
            PlayerOptOutMarker::OptOut,
            PlayerOptOutMarker::fromAboutMe('PSN100 OPTIN PSN100 OPTOUT')
        );
    }

    public function testIgnoresOtherText(): void
    {
        $texts = [
            '',
            'optout',
            'See me on psn100.net',
            'PSN100 optional',
            'PSN100 opt into this',
            'XPSN100 OPTOUT',
            'PSN1000 OPTOUT',
            "\xC3\x28 PSN100 OPTOUT",
        ];

        foreach ($texts as $text) {
            $this->assertSame(null, PlayerOptOutMarker::fromAboutMe($text), $text);
        }
    }
}
