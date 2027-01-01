<?php

declare(strict_types=1);

use PSN100\CheatDetection\PlayerCheatGame;
use PSN100\CheatDetection\PlayerCheatGameRepository;
use PSN100\CheatDetection\PlayerCheatGamesRenderer;

require_once __DIR__ . '/CheatTestCase.php';

final class PlayerCheatGamesTest extends CheatTestCase
{
    public function testFindForAccountListsGamesFromActiveAutoRulesOnly(): void
    {
        $this->addGame(10, 'NPWR00001_00', 'Zeta Game');
        $this->addGame(11, 'NPWR00002_00', 'Alpha Game');
        $this->addGame(12, 'NPWR00003_00', 'Review Game');
        $this->addGame(13, 'NPWR00004_00', 'Inactive Game');

        $zetaFirst = $this->addRule('NPWR00001_00', 1);
        $zetaSecond = $this->addRule('NPWR00001_00', 2);
        $alpha = $this->addRule('NPWR00002_00', 1);
        $review = $this->addRule('NPWR00003_00', 1, ['mode' => 'review']);
        $inactive = $this->addRule('NPWR00004_00', 1, ['is_active' => 0]);
        $otherPlayer = $this->addRule('NPWR00002_00', 5);

        foreach ([$zetaFirst, $zetaSecond, $alpha, $review, $inactive] as $ruleId) {
            $this->addFinding(1, $ruleId);
        }
        $this->addFinding(2, $otherPlayer);

        $games = new PlayerCheatGameRepository($this->database)->findForAccount(1);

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
        $this->addFinding(1, $this->addRule('NPWR09999_00', 1));

        $games = new PlayerCheatGameRepository($this->database)->findForAccount(1);

        $this->assertCount(1, $games);
        $this->assertSame(null, $games[0]->gameId);
        $this->assertSame('NPWR09999_00', $games[0]->gameName);
    }

    public function testFindForAccountReturnsNothingForManualFlag(): void
    {
        $this->assertSame([], new PlayerCheatGameRepository($this->database)->findForAccount(1));
    }

    public function testRenderLinksGamesAndEscapesNames(): void
    {
        $html = new PlayerCheatGamesRenderer()->render(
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
        $html = new PlayerCheatGamesRenderer()->render(
            [new PlayerCheatGame('NPWR00001_00', 10, 'Game')],
            'Player',
            4
        );

        $this->assertStringContainsString('found in this game:', $html);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function addRule(string $npCommunicationId, int $orderId, array $values = []): int
    {
        return $this->insertRule($values + [
            'rule_type' => 'unobtainable',
            'np_communication_id' => $npCommunicationId,
            'label' => 'Rule',
            'order_id' => $orderId,
        ]);
    }

    private function addFinding(int $accountId, int $ruleId): void
    {
        $this->fixture->execute(
            'INSERT INTO player_cheat_finding (account_id, rule_id, np_communication_id)
            SELECT ?, id, np_communication_id FROM cheat_rule WHERE id = ?',
            [$accountId, $ruleId]
        );
    }
}
