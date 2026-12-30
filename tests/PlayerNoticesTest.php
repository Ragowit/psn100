<?php

declare(strict_types=1);

use PSN100\Player;
use PSN100\PlayerNotices;
use PSN100\PlayerStatus;

require_once __DIR__ . '/TestCase.php';

final class PlayerNoticesTest extends TestCase
{
    public function testOnlyThePlayersWhoseTrophiesAreNotShownHaveARestriction(): void
    {
        foreach (PlayerStatus::cases() as $status) {
            $restriction = PlayerNotices::getRestriction(new Player(1, 'Hunter', $status));

            $this->assertSame($status->isRestricted(), $restriction !== null);
        }
    }

    public function testEveryStatusButTheNormalOneIsExplained(): void
    {
        $expected = [
            [PlayerStatus::NORMAL, null],
            [PlayerStatus::FLAGGED, 'funny looking trophy data'],
            [PlayerStatus::PRIVATE_PROFILE, '>private</a> profile. Make sure this player is no longer private'],
            [PlayerStatus::INACTIVE, 'has not played a game in over a year'],
            [PlayerStatus::UNAVAILABLE, 'no longer seems to exist at Sony'],
            [PlayerStatus::NEW_PLAYER, 'being scanned for the first time'],
        ];
        $this->assertSame(PlayerStatus::cases(), array_column($expected, 0));

        foreach ($expected as [$status, $text]) {
            $alerts = PlayerNotices::getAlerts(new Player(1, 'Hunter', $status, rank: 1));

            $this->assertCount($text === null ? 0 : 1, $alerts);
            $this->assertStringContainsString($text ?? '', $alerts[0] ?? '');
        }
    }

    public function testTellsHowManyTrophiesAreHidden(): void
    {
        $getAlerts = static fn (PlayerStatus $status): string
            => implode('', PlayerNotices::getAlerts(new Player(1, 'Hunter', $status, hiddenTrophies: 1234, rank: 1)));

        $this->assertStringContainsString('>hidden 1,234 of their trophies</a>', $getAlerts(PlayerStatus::NORMAL));
        $this->assertStringContainsString('>hidden 1,234 of their trophies</a>', $getAlerts(PlayerStatus::INACTIVE));

        foreach ([PlayerStatus::FLAGGED, PlayerStatus::PRIVATE_PROFILE, PlayerStatus::NEW_PLAYER] as $status) {
            $this->assertFalse(str_contains($getAlerts($status), 'hidden'));
        }
    }

    public function testTellsWhenThePlayerIsOutsideTheSiteStatistics(): void
    {
        foreach ([1 => 0, 10000 => 0, 10001 => 1, 0 => 1] as $rank => $alerts) {
            $this->assertCount($alerts, PlayerNotices::getAlerts(new Player(1, 'Hunter', rank: $rank)));
        }

        $this->assertCount(1, PlayerNotices::getAlerts(new Player(1, 'Hunter', PlayerStatus::INACTIVE, rank: 0)));
    }

    public function testAFlaggedPlayerCanFindTheDispute(): void
    {
        $this->assertSame(
            'https://github.com/Ragowit/psn100/issues?q=label%3Acheater%20Hunter%20OR%2042',
            PlayerNotices::getDisputeUrl('Hunter', '42')
        );
        $this->assertSame(
            'https://github.com/Ragowit/psn100/issues?q=label%3Acheater%20Hunter',
            PlayerNotices::getDisputeUrl('Hunter', null)
        );
        $this->assertStringContainsString(
            '<a href="https://github.com/Ragowit/psn100/issues?q=label%3Acheater%20Hunter%20OR%2042">Dispute</a>',
            PlayerNotices::getRestriction(new Player(42, 'Hunter', PlayerStatus::FLAGGED)) ?? ''
        );
    }
}
