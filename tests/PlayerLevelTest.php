<?php

declare(strict_types=1);

use PSN100\PlayerLevel;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

final class PlayerLevelTest extends MysqlTestCase
{
    public function testTheTextHasTwoDecimals(): void
    {
        foreach ([[401, 0, '401.00'], [401, 5, '401.05'], [1043, 50, '1043.50']] as [$level, $progress, $expected]) {
            $this->assertSame($expected, new PlayerLevel($level, $progress)->getText());
        }
    }

    public function testThePagesShowTheLevelAndABar(): void
    {
        $this->fixture->addPlayer('1', ['online_id' => 'Hunter', 'level' => 1043, 'progress' => 5]);
        $this->fixture->insert('player_ranking', ['account_id' => '1']);

        foreach (['/about', '/leaderboard/trophy', '/player/Hunter'] as $address) {
            $page = Dom\HTMLDocument::createFromString(PageProcess::visit($address), LIBXML_NOERROR);
            $star = $page->querySelector('img[src="/img/star.svg"]');
            $progress = $star?->nextElementSibling;
            $bar = $progress?->querySelector('.progress-bar');

            $this->assertSame([$address, '1,043', '5%', '5', 'width: 5%'], [
                $address,
                trim((string) $star?->nextSibling?->textContent),
                $progress?->getAttribute('title'),
                $progress?->getAttribute('aria-valuenow'),
                $bar?->getAttribute('style'),
            ]);
        }
    }

    public function testThePlayersPageIsDescribedWithTheLevel(): void
    {
        $this->fixture->addPlayer('1', ['online_id' => 'Hunter', 'level' => 401, 'progress' => 5, 'platinum' => 7]);

        $this->assertStringContainsString(
            'content="Level 401.05 ~ 0 Unique Games ~ 7 Unique Platinums"',
            PageProcess::visit('/player/Hunter')
        );
    }
}
