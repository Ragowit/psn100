<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\GameAvailabilityStatus;
use PSN100\PlayerStatusNotice;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;
use PSN100\Trophy;
use PSN100\TrophyMetaStatus;
use PSN100\TrophyType;

require_once __DIR__ . '/TestCase.php';

final class PlayerTrophyTest extends TestCase
{
    private const array ROW = [
        'game_id' => 7,
        'game_name' => 'Game',
        'game_icon_url' => 'game.png',
        'game_platform' => 'PS4',
        'game_status' => 0,
        'game_region' => null,
        'trophy_id' => 42,
        'trophy_type' => 'gold',
        'trophy_name' => 'Rags & Riches',
        'trophy_detail' => "Get <rich>.\nTwice.",
        'trophy_icon_url' => 'trophy.png',
        'progress_target_value' => null,
        'reward_name' => null,
        'reward_image_url' => null,
        'rarity_percent' => '0.50',
        'in_game_rarity_percent' => '50.00',
        'trophy_status' => 0,
    ];

    public function testATrophyHasItsOwnPageAndPicture(): void
    {
        $trophy = PlayerTrophy::fromRow(self::ROW)->trophy;

        $this->assertSame('/trophy/42-rags-and-riches', $trophy->getPath());
        $this->assertSame('/trophy/42-rags-and-riches/Player_Name', $trophy->getPath('Player_Name'));
        $this->assertSame('/img/trophy/trophy.png', $trophy->getIconPath());
        $this->assertSame('/game/7-game', $trophy->game->getPath());

        $ps5Game = new Game(8, 'Game', platform: 'PS5');
        $trophy = PlayerTrophy::fromRow(['trophy_icon_url' => '.png'] + self::ROW, $ps5Game)->trophy;
        $this->assertSame('/img/missing-ps5-game-and-trophy.png', $trophy->getIconPath());
        $this->assertTrue($trophy->game === $ps5Game);
    }

    public function testEachScaleNamesItsOwnPercentage(): void
    {
        $trophy = PlayerTrophy::fromRow(self::ROW)->trophy;
        $this->assertSame('<span class="trophy-rare">0.50%<br>Rare</span>', $trophy->renderRarity(RarityScale::Rarity));
        $this->assertSame(
            '<span class="trophy-uncommon">50.00%<br>Uncommon</span>',
            $trophy->renderRarity(RarityScale::Difficulty)
        );

        $trophy = PlayerTrophy::fromRow(['trophy_status' => 1] + self::ROW)->trophy;
        $this->assertSame('<span>0.50%<br>Unobtainable</span>', $trophy->renderRarity(RarityScale::Rarity));
    }

    public function testATrophyCountsWhenBothItAndItsGameDo(): void
    {
        $delistedGame = new Game(1, 'Game', status: GameAvailabilityStatus::DELISTED);
        $unobtainable = TrophyMetaStatus::Unobtainable;

        $this->assertTrue(PlayerTrophy::fromRow(self::ROW)->trophy->isCounted());
        $this->assertFalse(PlayerTrophy::fromRow(self::ROW, $delistedGame)->trophy->isCounted());
        $this->assertFalse(PlayerTrophy::fromRow(['trophy_status' => $unobtainable->value] + self::ROW)->trophy->isCounted());
    }

    public function testDetailsHaveTheProgressAndTheReward(): void
    {
        $detail = "Get &lt;rich&gt;.<br />\nTwice.";
        $row = [
            'progress_target_value' => 25,
            'reward_name' => 'An <avatar>',
            'reward_image_url' => 'avatar.png',
        ] + self::ROW;
        $reward = '<br>Reward: <a href="/img/reward/avatar.png">An &lt;avatar&gt;</a>';

        $this->assertSame($detail, PlayerTrophy::fromRow(self::ROW)->renderDetails());
        $this->assertSame("{$detail}<br><b>0/25</b>{$reward}", PlayerTrophy::fromRow($row)->renderDetails());
        $this->assertSame(
            "{$detail}<br><b>7/25</b>{$reward}",
            PlayerTrophy::fromRow($row + ['earned' => 0, 'progress' => 7])->renderDetails()
        );
        $this->assertSame(
            "{$detail}<br><b>25/25</b>{$reward}",
            PlayerTrophy::fromRow($row + ['earned' => 1, 'progress' => 24])->renderDetails(),
            'The progress can stop before the target.'
        );
    }

    public function testOnlyAnEarnedTrophyHasABadge(): void
    {
        $this->assertSame('', PlayerTrophy::fromRow(self::ROW)->renderEarnedBadge());
        $this->assertStringContainsString(
            'data-prefix="Earned " data-timestamp="2026-01-02 03:04:05"',
            PlayerTrophy::fromRow(self::ROW + ['earned' => 1, 'earned_date' => '2026-01-02 03:04:05'])
                ->renderEarnedBadge()
        );
        $this->assertStringContainsString(
            'data-fallback="Earned"',
            PlayerTrophy::fromRow(self::ROW + ['earned' => 1, 'earned_date' => null])->renderEarnedBadge()
        );
    }

    public function testTheTableHasAColumnForEachScale(): void
    {
        $trophies = [PlayerTrophy::fromRow(self::ROW), PlayerTrophy::fromRow(['trophy_status' => 1] + self::ROW)];

        $table = $this->renderTable($trophies, RarityScale::cases());
        $this->assertStringContainsString('>Rarity</th>', $table);
        $this->assertStringContainsString('>Difficulty</th>', $table);
        $this->assertSame(1, substr_count($table, '<tr class="table-warning">'));
        $this->assertStringContainsString('href="/trophy/42-rags-and-riches/Player"', $table);
        $this->assertStringContainsString(new Trophy(new Game(1, ''), 1, TrophyType::Gold, '')->type->renderIcon(50), $table);

        $table = $this->renderTable([], [RarityScale::Difficulty], PlayerStatusNotice::privateProfile());
        $this->assertFalse(str_contains($table, '>Rarity</th>'));
        $this->assertStringContainsString('<td colspan="5"', $table);
        $this->assertStringContainsString('private</a> profile', $table);
    }

    /**
     * @param list<PlayerTrophy> $trophies
     * @param non-empty-list<RarityScale> $rarityScales
     */
    private function renderTable(
        array $trophies,
        array $rarityScales,
        ?PlayerStatusNotice $playerStatusNotice = null,
        ?string $playerOnlineId = 'Player',
    ): string {
        ob_start();
        require __DIR__ . '/../wwwroot/trophy_table.php';

        return (string) ob_get_clean();
    }
}
