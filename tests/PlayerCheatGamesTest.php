<?php

declare(strict_types=1);

use PSN100\CheatDetection\PlayerCheatGame;
use PSN100\CheatDetection\PlayerCheatGameRepository;
use PSN100\CheatDetection\PlayerCheatGamesRenderer;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';
require_once __DIR__ . '/../wwwroot/classes/Html.php';
require_once __DIR__ . '/../wwwroot/classes/PlayerUrlBuilder.php';
require_once __DIR__ . '/../wwwroot/classes/Utility.php';

final class PlayerCheatGamesTest extends TestCase
{
    public function testFindForAccountListsGamesFromActiveAutoRulesOnly(): void
    {
        $database = CheatDetectionTestDatabase::create();
        CheatDetectionTestDatabase::addGame($database, 10, 'NPWR00001_00', 'Zeta Game');
        CheatDetectionTestDatabase::addGame($database, 11, 'NPWR00002_00', 'Alpha Game');
        CheatDetectionTestDatabase::addGame($database, 12, 'NPWR00003_00', 'Review Game');
        CheatDetectionTestDatabase::addGame($database, 13, 'NPWR00004_00', 'Inactive Game');

        $zetaFirst = $this->rule($database, 'NPWR00001_00', 1);
        $zetaSecond = $this->rule($database, 'NPWR00001_00', 2);
        $alpha = $this->rule($database, 'NPWR00002_00', 1);
        $review = $this->rule($database, 'NPWR00003_00', 1, ['mode' => 'review']);
        $inactive = $this->rule($database, 'NPWR00004_00', 1, ['is_active' => 0]);
        $otherPlayer = $this->rule($database, 'NPWR00002_00', 5);

        foreach ([$zetaFirst, $zetaSecond, $alpha, $review, $inactive] as $ruleId) {
            $this->finding($database, 1, $ruleId);
        }
        $this->finding($database, 2, $otherPlayer);

        $games = (new PlayerCheatGameRepository($database))->findForAccount(1);

        $this->assertSame(
            [['NPWR00002_00', 11, 'Alpha Game'], ['NPWR00001_00', 10, 'Zeta Game']],
            array_map(
                static fn(PlayerCheatGame $game): array => [$game->npCommunicationId, $game->gameId, $game->gameName],
                $games
            )
        );
    }

    public function testFindForAccountFallsBackToNpCommunicationIdWithoutGame(): void
    {
        $database = CheatDetectionTestDatabase::create();
        $this->finding($database, 1, $this->rule($database, 'NPWR09999_00', 1));

        $games = (new PlayerCheatGameRepository($database))->findForAccount(1);

        $this->assertCount(1, $games);
        $this->assertSame(null, $games[0]->gameId);
        $this->assertSame('NPWR09999_00', $games[0]->gameName);
    }

    public function testFindForAccountReturnsNothingForManualFlag(): void
    {
        $database = CheatDetectionTestDatabase::create();

        $this->assertSame([], (new PlayerCheatGameRepository($database))->findForAccount(1));
    }

    public function testRenderLinksGamesAndEscapesNames(): void
    {
        $html = (new PlayerCheatGamesRenderer(new Utility()))->render(
            [
                new PlayerCheatGame('NPWR00001_00', 10, 'Tom & <Jerry>'),
                new PlayerCheatGame('NPWR00002_00', null, 'NPWR00002_00'),
            ],
            'Some<Player>',
            4
        );

        $this->assertStringContainsString('Irregular trophy data was found in these games:', $html);
        $this->assertStringContainsString('Tom &amp; &lt;Jerry&gt;</a>', $html);
        $this->assertStringContainsString('href="/game/10-tom-and-jerry/Some%3CPlayer%3E"', $html);
        $this->assertStringContainsString('<td colspan="4" class="text-center">NPWR00002_00</td>', $html);
        $this->assertFalse(str_contains($html, '<Jerry>'));
    }

    public function testRenderUsesSingularForOneGame(): void
    {
        $html = (new PlayerCheatGamesRenderer(new Utility()))->render(
            [new PlayerCheatGame('NPWR00001_00', 10, 'Game')],
            'Player',
            4
        );

        $this->assertStringContainsString('found in this game:', $html);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function rule(PDO $database, string $npCommunicationId, int $orderId, array $values = []): int
    {
        return CheatDetectionTestDatabase::insertRule($database, $values + [
            'rule_type' => 'unobtainable',
            'np_communication_id' => $npCommunicationId,
            'label' => 'Rule',
            'order_id' => $orderId,
        ]);
    }

    private function finding(PDO $database, int $accountId, int $ruleId): void
    {
        $database
            ->prepare(
                'INSERT INTO player_cheat_finding (account_id, rule_id, np_communication_id)
                 SELECT ?, id, np_communication_id FROM cheat_rule WHERE id = ?'
            )
            ->execute([$accountId, $ruleId]);
    }
}
